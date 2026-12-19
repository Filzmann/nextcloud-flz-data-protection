<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Contract\OrganizationSnapshotSource;
use OCA\FlzDataProtection\Db\RetentionExecutionActivationRepositoryInterface;
use OCA\FlzDataProtection\Service\DataProtectionAuthorizationService;
use OCA\FlzDataProtection\Service\DataProtectionPermissionChecker;
use OCA\FlzDataProtection\Service\OrganizationGroupPolicy;
use OCA\FlzDataProtection\Service\PermissionAssignmentsService;
use OCA\FlzDataProtection\Service\RetentionAccessService;
use OCA\FlzDataProtection\Service\RetentionExecutionActivationService;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};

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

$config = new class implements IAppConfig {
    public array $values = [];
    public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $this->values[$key] ?? $default; }
    public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool { return $default; }
    public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void { $this->values[$key] = $value; }
    public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void {}
};
$groups = new class implements IGroupManager {
    public array $memberships = [
        'dpo-user' => ['Datenschutzbeauftragte'],
    ];
    public array $admins = ['native-admin'];
    public bool $failMembership = false;
    public function isAdmin(string $uid): bool { return in_array($uid, $this->admins, true); }
    public function isInGroup(string $uid, string $gid): bool {
        if ($this->failMembership) throw new RuntimeException('group backend unavailable');
        return in_array($gid, $this->memberships[$uid] ?? [], true);
    }
    public function groupExists(string $gid): bool { return in_array($gid, ['Datenschutzbeauftragte'], true); }
};
$source = new class implements OrganizationSnapshotSource {
    public function snapshot(): ?array {
        return [
            'contractVersion' => '1.0',
            'valid' => true,
            'roles' => [],
            'areas' => [],
        ];
    }
};
$sessionFor = static function (?string $uid): IUserSession {
    return new class($uid) implements IUserSession {
        public function __construct(private ?string $uid) {}
        public function getUser(): ?IUser {
            if ($this->uid === null) return null;
            return new class($this->uid) implements IUser {
                public function __construct(private string $uid) {}
                public function getUID(): string { return $this->uid; }
            };
        }
    };
};
$clock = new class implements ITimeFactory {
    public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-12-19T10:00:00+00:00'); }
};

$assignments = new PermissionAssignmentsService($config, $groups, new OrganizationGroupPolicy($source, $groups));
$authorization = new DataProtectionAuthorizationService($sessionFor(''), $groups, $assignments, $logger);
$authorizationFor = static function (string $uid) use ($sessionFor, $groups, $assignments, $logger): DataProtectionPermissionChecker {
    return new DataProtectionAuthorizationService($sessionFor($uid), $groups, $assignments, $logger);
};

// DPO-Gruppe steuert die fachliche Prüfung (Default-Zuordnung Datenschutzbeauftragte).
$assertSame(true, $authorizationFor('dpo-user')->has(PermissionAssignmentsService::RETENTION_REVIEW), 'Ein Mitglied der DPO-Gruppe muss das fachliche REVIEW-Recht erhalten.');
$assertSame(false, $authorizationFor('native-admin')->has(PermissionAssignmentsService::RETENTION_REVIEW), 'Nativer Adminstatus allein darf kein fachliches REVIEW-Recht erteilen.');
$assertSame(false, $authorizationFor('ordinary-user')->has(PermissionAssignmentsService::RETENTION_REVIEW), 'Ein gewöhnliches Konto erhält kein REVIEW-Recht.');
$assertSame(false, $authorizationFor('')->has(PermissionAssignmentsService::RETENTION_REVIEW), 'Anonyme Aufrufe erhalten kein REVIEW-Recht.');
$groups->failMembership = true;
$assertSame(false, $authorizationFor('dpo-user')->has(PermissionAssignmentsService::RETENTION_REVIEW), 'Gruppenbackend-Fehler müssen deny by default liefern.');
$groups->failMembership = false;

// Fachlicher REVIEW-Zugriff: DPO-Gruppe ja, nativer Admin ohne ADR-0004-Freigabe nein.
$grants = new class implements TemporaryAdminAccessChecker {
    public array $active = [];
    public function hasActiveGrant(string $uid): bool { return in_array($uid, $this->active, true); }
};
$accessFor = static function (string $uid) use ($sessionFor, $groups, $authorizationFor, $grants): RetentionAccessService {
    return new RetentionAccessService($sessionFor($uid), $groups, $authorizationFor($uid), $grants);
};
$assertSame(true, $accessFor('dpo-user')->canReview(), 'Die DPO-Gruppe muss den fachlichen REVIEW-Zugriff erhalten.');
$assertSame(false, $accessFor('native-admin')->canReview(), 'Nativer Admin ohne app-lokale Freigabe darf REVIEW nicht lesen.');
$grants->active = ['native-admin'];
$assertSame(true, $accessFor('native-admin')->canReview(), 'Nativer Admin mit aktiver ADR-0004-Freigabe erhält REVIEW.');
$grants->active = [];

// Technische Aktivierung: ausschließlich native Admins, revisionsgesichert, deny by default.
$repository = new class implements RetentionExecutionActivationRepositoryInterface {
    /** @var list<array<string, mixed>> */
    public array $rows = [];
    public function latest(): ?array { return $this->rows === [] ? null : $this->rows[array_key_last($this->rows)]; }
    public function history(): array { return $this->rows; }
    public function historyForUid(string $uid, int $limit, int $offset, DateTimeImmutable $asOf): array { return []; }
    public function appendIfCurrent(array $configuration, int $expectedRevision): array {
        if ((int)($this->latest()['revision'] ?? 0) !== $expectedRevision) {
            throw new DomainException('Die technische Aktivierung wurde zwischenzeitlich geändert.');
        }
        $configuration['revision'] = $expectedRevision + 1;
        $this->rows[] = $configuration;
        return $configuration;
    }
    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array { return []; }
    public function supersededAtOf(int $revision): ?DateTimeImmutable { return null; }
    public function findRevisionForUpdate(int $revision): ?array { return null; }
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool { return false; }
};
$activationFor = static function (string $uid) use ($repository, $groups, $sessionFor, $clock): RetentionExecutionActivationService {
    return new RetentionExecutionActivationService($repository, $groups, $sessionFor($uid), $clock);
};
$assertSame(true, $activationFor('native-admin')->canConfigure(), 'Ein nativer Admin muss die technische Aktivierung konfigurieren dürfen.');
$assertSame(false, $activationFor('dpo-user')->canConfigure(), 'Ein DPO-Gruppenmitglied ohne Adminstatus darf die technische Aktivierung nicht konfigurieren.');
$assertSame(false, $activationFor('')->canConfigure(), 'Anonyme Aufrufe dürfen die technische Aktivierung nicht konfigurieren.');

$rowsBefore = $repository->rows;
$validActivation = [
    'enabled' => true,
    'backupRegularDays' => 365,
    'backupBufferDays' => 5,
    'backupVerifiedAt' => '2026-12-18T09:00:00+00:00',
    'restoreVerifiedAt' => '2026-12-18T11:00:00+00:00',
    'verificationDueAt' => '2027-12-01T00:00:00+00:00',
    'expectedRevision' => 0,
];
try {
    $activationFor('dpo-user')->save($validActivation);
    throw new RuntimeException('Ein DPO-Gruppenmitglied ohne Adminstatus konnte die technische Aktivierung schreiben.');
} catch (DomainException) {
}
$assertSame($rowsBefore, $repository->rows, 'Eine verweigerte Aktivierung hatte Nebenwirkungen.');
$saved = $activationFor('native-admin')->save($validActivation);
$assertSame(true, $saved['executionAvailable'], 'Die revisionsgesicherte Aktivierung durch den nativen Admin muss greifen.');
$assertSame(1, count($repository->rows), 'Die Aktivierung muss genau eine Revision anhängen.');

echo "Retention V2 authorization boundary tests passed.\n";
