<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Controller\RetentionRestoreRevalidationController;
use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionRestoreRevalidationRepositoryInterface;
use OCA\FlzDataProtection\PublicApi\V2\RegisterRetentionExecutionProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPage;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPolicy;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProviderDescriptor;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionResult;
use OCA\FlzDataProtection\Service\RetentionExecutionProfileStatus;
use OCA\FlzDataProtection\Service\RetentionRestoreRevalidationService;
use OCA\FlzDataProtection\Tests\Support\FakeL10N;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

$logger = new class implements LoggerInterface {
    public function emergency(string|\Stringable $message, array $context = []): void {}
    public function alert(string|\Stringable $message, array $context = []): void {}
    public function critical(string|\Stringable $message, array $context = []): void {}
    public function error(string|\Stringable $message, array $context = []): void {}
    public function warning(string|\Stringable $message, array $context = []): void {}
    public function notice(string|\Stringable $message, array $context = []): void {}
    public function info(string|\Stringable $message, array $context = []): void {}
    public function debug(string|\Stringable $message, array $context = []): void {}
    public function log(mixed $level, string|\Stringable $message, array $context = []): void {}
};

$repository = new class implements RetentionRestoreRevalidationRepositoryInterface {
    /** @var list<array<string, mixed>> */
    public array $rows = [];
    public function latest(): ?array { return $this->rows === [] ? null : $this->rows[array_key_last($this->rows)]; }
    public function history(): array { return $this->rows; }
    public function appendIfCurrent(array $record, int $expectedRevision): array {
        if ((int)($this->latest()['revision'] ?? 0) !== $expectedRevision) {
            throw new DomainException('Die Wiederherstellungs-Revalidierung wurde zwischenzeitlich geändert.');
        }
        $record['revision'] = $expectedRevision + 1;
        $this->rows[] = $record;
        return $record;
    }
};
$holds = new class implements RetentionHoldRepositoryInterface {
    public function activeFor(string $policyId, string $recordReference): ?array { return null; }
    public function place(string $policyId, string $recordReference, string $reasonCode, string $evidenceReference, string $placedBy, DateTimeImmutable $placedAt, DateTimeImmutable $reviewDueAt): int { return 1; }
    public function releaseActive(string $policyId, string $recordReference, string $releasedBy, DateTimeImmutable $releasedAt): bool { return false; }
};
$provider = new class implements RetentionExecutionProvider {
    public function descriptor(): RetentionExecutionProviderDescriptor { return new RetentionExecutionProviderDescriptor('flzrooms', 'Filzmann Raumplaner', '2.0', 100); }
    public function policies(): array { return [new RetentionExecutionPolicy('room_booking_delete', 'Raumbuchungen', 'Löschung', 'COMPLETED_AT', 'P1Y', 'DELETE', '2.1')]; }
    public function plan(RetentionExecutionRequest $request): RetentionExecutionPage { return new RetentionExecutionPage(); }
    public function execute(RetentionExecutionBatch $batch): RetentionExecutionResult { return new RetentionExecutionResult([], [], [], []); }
};
$events = new class($provider) implements IEventDispatcher {
    public function __construct(private RetentionExecutionProvider $provider) {}
    public function dispatchTyped(Event $event): Event {
        if (!$event instanceof RegisterRetentionExecutionProvidersEvent) throw new RuntimeException('Unexpected event.');
        $event->register($this->provider);
        return $event;
    }
};
$activation = new class implements RetentionExecutionProfileStatus {
    public function status(): array {
        return [
            'executionAvailable' => true,
            'blockers' => [],
            'configuration' => ['revision' => 1, 'approvedPolicyIds' => ['flzrooms:room_booking_delete']],
        ];
    }
};
$groups = new class implements IGroupManager {
    public function isAdmin(string $uid): bool { return $uid === 'native-admin'; }
    public function isInGroup(string $uid, string $gid): bool { return $uid === 'dpo-user' && $gid === 'Datenschutzbeauftragte'; }
    public function groupExists(string $gid): bool { return true; }
};
$session = new class implements IUserSession {
    public string $uid = 'native-admin';
    public function getUser(): ?IUser {
        if ($this->uid === '') return null;
        return new class($this->uid) implements IUser {
            public function __construct(private string $uid) {}
            public function getUID(): string { return $this->uid; }
        };
    }
};
$clock = new class implements ITimeFactory {
    public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-12-19T10:00:00+00:00'); }
};

$service = new RetentionRestoreRevalidationService($activation, $events, $holds, $repository, $groups, $session, $clock, $logger);
$controller = new RetentionRestoreRevalidationController(new class implements IRequest {}, $service, new FakeL10N());

// Allow: nativer Admin liest und revalidiert.
if ($controller->show()->getStatus() !== 200) {
    throw new RuntimeException('Ein nativer Admin kann den Revalidierungsstatus nicht lesen.');
}
$response = $controller->revalidate('2026-12-19T10:00:00+00:00');
if ($response->getStatus() !== 200 || ($response->getData()['report']['result'] ?? null) !== 'passed') {
    throw new RuntimeException('Ein nativer Admin kann die Post-Restore-Revalidierung nicht auslösen: ' . json_encode($response->getData()));
}
if (count($repository->rows) !== 1) {
    throw new RuntimeException('Die Revalidierung wurde nicht revisionsgesichert persistiert.');
}

// Ungültiger Bewertungszeitpunkt: 400 ohne Schreibzugriff.
$rowsBefore = $repository->rows;
$bad = $controller->revalidate('kein-datum');
if ($bad->getStatus() !== 400 || $repository->rows !== $rowsBefore) {
    throw new RuntimeException('Ein ungültiger Bewertungszeitpunkt muss 400 ohne Nebenwirkung liefern.');
}

// Deny: DPO-Gruppenmitglied ohne nativen Adminstatus und anonyme Aufrufe.
$session->uid = 'dpo-user';
if ($controller->show()->getStatus() !== 403 || $controller->revalidate('2026-12-19T10:00:00+00:00')->getStatus() !== 403) {
    throw new RuntimeException('Ein DPO-Gruppenmitglied ohne Adminstatus erhielt Zugriff auf die technische Revalidierung.');
}
if ($repository->rows !== $rowsBefore) {
    throw new RuntimeException('Eine verweigerte Revalidierung hatte Nebenwirkungen.');
}
$session->uid = '';
if ($controller->show()->getStatus() !== 403 || $controller->revalidate(null)->getStatus() !== 403) {
    throw new RuntimeException('Anonyme Aufrufe erhielten Zugriff auf die technische Revalidierung.');
}

echo "Retention restore revalidation controller contract passed.\n";
