<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Tests\Support\FakeL10N;
use OCA\FlzDataProtection\Controller\RetentionReviewController;
use OCA\FlzDataProtection\PublicApi\V1\RegisterRetentionProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RetentionCandidate;
use OCA\FlzDataProtection\PublicApi\V1\RetentionPolicy;
use OCA\FlzDataProtection\PublicApi\V1\RetentionPreviewPage;
use OCA\FlzDataProtection\PublicApi\V1\RetentionPreviewRequest;
use OCA\FlzDataProtection\PublicApi\V1\RetentionProvider;
use OCA\FlzDataProtection\PublicApi\V1\RetentionProviderDescriptor;
use OCA\FlzDataProtection\Service\RetentionAccessService;
use OCA\FlzDataProtection\Service\RetentionPreviewAggregator;
use OCA\FlzDataProtection\Service\DataProtectionPermissionChecker;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
use OCP\AppFramework\Http\Http;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) throw new RuntimeException($message);
};

$store = new class implements IAppConfig {
    public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $default; }
    public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool { return $default; }
    public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void {}
    public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void {}
};
$groups = new class implements IGroupManager {
    public function isAdmin(string $uid): bool { return $uid === 'admin-user'; }
    public function isInGroup(string $uid, string $gid): bool { return false; }
    public function groupExists(string $gid): bool { return true; }
};
$sessionFor = static fn(string $uid): IUserSession => new class($uid) implements IUserSession {
    public function __construct(private string $uid) {}
    public function getUser(): ?IUser { return new class($this->uid) implements IUser {
        public function __construct(private string $uid) {}
        public function getUID(): string { return $this->uid; }
    }; }
};
$provider = new class implements RetentionProvider {
    public function descriptor(): RetentionProviderDescriptor { return new RetentionProviderDescriptor('review_app', 'Review App', '1.0', 20); }
    public function policies(): array { return [new RetentionPolicy('record-review', 'Metadaten', 'Prüfung', 'CREATED_AT', 180, 'REVIEW', '1.0')]; }
    public function preview(RetentionPreviewRequest $request): RetentionPreviewPage {
        return new RetentionPreviewPage('complete', [new RetentionCandidate('record-review', 'review:1', '2026-01-01T00:00:00+00:00', 'REVIEW', 'Frist überschritten.')]);
    }
};
$dispatches = 0;
$events = new class($provider, $dispatches) implements IEventDispatcher {
    public function __construct(private RetentionProvider $provider, private int &$dispatches) {}
    public function dispatchTyped(Event $event): Event {
        $this->dispatches++;
        if ($event instanceof RegisterRetentionProvidersEvent) $event->register($this->provider);
        return $event;
    }
};
$request = new class implements IRequest {};
$aggregator = new RetentionPreviewAggregator($events);
$grants = new class implements TemporaryAdminAccessChecker {
    public array $active = ['admin-user'];
    public function hasActiveGrant(string $uid): bool { return in_array($uid, $this->active, true); }
};

$deniedChecker = new class implements DataProtectionPermissionChecker { public function has(string $permission): bool { return false; } };
$denied = new RetentionReviewController($request, new RetentionAccessService($sessionFor('ordinary-user'), $groups, $deniedChecker, $grants), $aggregator, new FakeL10N());
$assertSame(Http::STATUS_FORBIDDEN, $denied->report()->getStatus(), 'Ein unberechtigtes Konto erhielt die REVIEW-Vorschau.');
$assertSame(0, $dispatches, 'Ein verweigerter REVIEW-Aufruf hat Provider entdeckt.');

$allowedChecker = new class implements DataProtectionPermissionChecker { public function has(string $permission): bool { return false; } };
$allowed = new RetentionReviewController($request, new RetentionAccessService($sessionFor('admin-user'), $groups, $allowedChecker, $grants), $aggregator, new FakeL10N());
$response = $allowed->report();
$assertSame(Http::STATUS_OK, $response->getStatus(), 'Die aktive Adminfreigabe wurde nicht erlaubt.');
$assertSame(1, $dispatches, 'Der erlaubte REVIEW-Aufruf muss genau eine Discovery auslösen.');
$assertSame('REVIEW', $response->getData()['providers']['review_app']['candidates'][0]['action'] ?? null, 'Die API liefert keinen REVIEW-Kandidaten.');
$assertSame(1, (new ReflectionMethod($allowed, 'report'))->getNumberOfParameters(), 'Die REVIEW-API besitzt keinen ausschließlich opaken Fortsetzungsparameter.');
$invalidContinuation = $allowed->report('manipulated');
$assertSame(Http::STATUS_BAD_REQUEST, $invalidContinuation->getStatus(), 'Ein manipulierter Fortsetzungs-Token wurde nicht kontrolliert abgelehnt.');

echo "Retention review controller tests passed.\n";
