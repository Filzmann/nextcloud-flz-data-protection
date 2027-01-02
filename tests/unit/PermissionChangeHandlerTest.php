<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
    if (!interface_exists(IEventListener::class)) {
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace OCA\FlzPermissionMatrix\PublicApi\V1 {
    interface PermissionChangeHandler {
        public function descriptor(): PermissionChangeHandlerDescriptor;
        public function supports(string $objectType, string $object, string $appId): bool;
        public function grant(string $object, string $appId, string $group): array;
        public function revoke(string $object, string $appId, string $group): array;
    }
    interface DetailedPermissionChangeHandler extends PermissionChangeHandler {
        public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool;
        public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
        public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
    }
    final class PermissionChangeHandlerDescriptor {
        public function __construct(private string $appId, private string $displayName, private string $contractVersion, private array $capabilities) {}
        public function appId(): string { return $this->appId; }
        public function capabilities(): array { return $this->capabilities; }
    }
    final class RegisterPermissionChangeHandlersEvent extends \OCP\EventDispatcher\Event {
        public array $registered = [];
        public function register(PermissionChangeHandler $handler): void { $this->registered[$handler->descriptor()->appId()] = $handler; }
        public function handlers(): array { return $this->registered; }
    }
}

namespace {
    use OCA\FlzDataProtection\Contract\OrganizationSnapshotSource;
    use OCA\FlzDataProtection\Permission\DataProtectionPermissionChangeHandler;
    use OCA\FlzDataProtection\Permission\DataProtectionPermissionChangeHandlerListener;
    use OCA\FlzDataProtection\Service\OrganizationGroupPolicy;
    use OCA\FlzDataProtection\Service\PermissionAssignmentsService;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
    use OCP\EventDispatcher\Event;
    use OCP\IAppConfig;
    use OCP\IGroupManager;

    $fail = static function (string $message): void { throw new RuntimeException($message); };
    $assertTrue = static function (bool $cond, string $message) use ($fail): void { if (!$cond) $fail($message); };
    $assertSame = static function ($expected, $actual, string $message) use ($fail): void {
        if ($expected !== $actual) $fail($message . ' | erwartet: ' . var_export($expected, true) . ', erhalten: ' . var_export($actual, true));
    };

    $config = new class implements IAppConfig {
        public array $values = [];
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $this->values[$key] ?? $default; }
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string { return $default; }
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool { return $default; }
        public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int { return $default; }
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void {}
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void {}
        public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void {}
    };
    $groups = new class implements IGroupManager {
        public function groupExists(string $gid): bool { return in_array($gid, ['Datenschutzbeauftragte', 'Org-Datenschutz'], true); }
        public function isInGroup(string $uid, string $gid): bool { return false; }
        public function isAdmin(string $uid): bool { return false; }
        public function getUserGroupIds($user): array { return []; }
    };
    $source = new class implements OrganizationSnapshotSource {
        public function snapshot(): ?array {
            return [
                'contractVersion' => '1.0',
                'valid' => true,
                'roles' => ['data-protection' => ['groupId' => 'Org-Datenschutz', 'label' => 'Datenschutzrolle']],
                'areas' => [],
            ];
        }
    };
    $assignments = new PermissionAssignmentsService($config, $groups, new OrganizationGroupPolicy($source, $groups));
    $handler = new DataProtectionPermissionChangeHandler($assignments);

    // Descriptor + Supports
    $assertSame('flz_data_protection', $handler->descriptor()->appId(), 'Descriptor-App-ID');
    $assertSame(['right-change'], $handler->descriptor()->capabilities(), 'Descriptor-Capability');
    $assertTrue($handler->supports('AppPermission', 'Retention-REVIEW', 'flz_data_protection'), 'supports eigene App');
    $assertTrue(!$handler->supports('AppPermission', 'Retention-REVIEW', 'flzrooms'), 'supports fremde App abgelehnt');
    $assertTrue($handler->supportsDetailed('AppPermission', 'Retention-REVIEW', PermissionAssignmentsService::RETENTION_REVIEW, 'flz_data_protection'), 'supportsDetailed bekanntes Recht');
    $assertTrue(!$handler->supportsDetailed('AppPermission', 'Selbstauskunft', 'personal-data.self', 'flz_data_protection'), 'Self-Zeile bleibt read-only');
    $assertTrue(!$handler->supportsDetailed('AppPermission', 'X', 'unbekannt', 'flz_data_protection'), 'unbekanntes Recht abgelehnt');

    // Base grant/revoke ohne Permission-Key -> DomainException
    foreach (['grant', 'revoke'] as $method) {
        try {
            $handler->{$method}('Retention-REVIEW', 'flz_data_protection', 'Org-Datenschutz');
            $fail('Base ' . $method . ' muss DomainException werfen');
        } catch (DomainException $e) {
            $assertTrue(true, '');
        }
    }

    // Default: jedes Recht = Datenschutzbeauftragte
    $assertSame(['Datenschutzbeauftragte'], $assignments->groupsFor(PermissionAssignmentsService::RETENTION_REVIEW), 'Default DPO-Gruppe');

    // Grant Org-Datenschutz zu retention.review
    $result = $handler->grantDetailed('AppPermission', 'Retention-REVIEW', PermissionAssignmentsService::RETENTION_REVIEW, 'flz_data_protection', 'Org-Datenschutz');
    $assertSame(['Datenschutzbeauftragte'], $result['before'], 'grant before');
    $assertSame(['Datenschutzbeauftragte', 'Org-Datenschutz'], $result['after'], 'grant after');
    $assertSame(['Datenschutzbeauftragte', 'Org-Datenschutz'], $assignments->groupsFor(PermissionAssignmentsService::RETENTION_REVIEW), 'grant persistiert nativ');

    // Idempotenz
    $result = $handler->grantDetailed('AppPermission', 'Retention-REVIEW', PermissionAssignmentsService::RETENTION_REVIEW, 'flz_data_protection', 'Org-Datenschutz');
    $assertSame($result['before'], $result['after'], 'grant idempotent');

    // Revoke Org-Datenschutz
    $result = $handler->revokeDetailed('AppPermission', 'Retention-REVIEW', PermissionAssignmentsService::RETENTION_REVIEW, 'flz_data_protection', 'Org-Datenschutz');
    $assertSame(['Datenschutzbeauftragte', 'Org-Datenschutz'], $result['before'], 'revoke before');
    $assertSame(['Datenschutzbeauftragte'], $result['after'], 'revoke after');

    // Revoke der letzten Gruppe -> native Schutzregel (mindestens eine Gruppe) greift
    try {
        $handler->revokeDetailed('AppPermission', 'Retention-REVIEW', PermissionAssignmentsService::RETENTION_REVIEW, 'flz_data_protection', 'Datenschutzbeauftragte');
        $fail('Letzte Gruppe entziehen muss InvalidArgumentException werfen');
    } catch (InvalidArgumentException $e) {
        $assertTrue(true, '');
    }
    $assertSame(['Datenschutzbeauftragte'], $assignments->groupsFor(PermissionAssignmentsService::RETENTION_REVIEW), 'Fehlerfall schreibt nicht');

    // Unbekannte/fremde Gruppe -> InvalidArgumentException
    try {
        $handler->grantDetailed('AppPermission', 'Retention-REVIEW', PermissionAssignmentsService::RETENTION_REVIEW, 'flz_data_protection', 'Fremdgruppe');
        $fail('Nicht erlaubte Gruppe muss InvalidArgumentException werfen');
    } catch (InvalidArgumentException $e) {
        $assertTrue(true, '');
    }

    // Anderes Recht unberührt
    $assertSame(['Datenschutzbeauftragte'], $assignments->groupsFor(PermissionAssignmentsService::RISK_SCOPE_CONFIGURE), 'anderes Recht unberührt');

    // Listener registriert den Handler am Event
    $event = new RegisterPermissionChangeHandlersEvent();
    $listener = new DataProtectionPermissionChangeHandlerListener($handler);
    $assertTrue($listener instanceof \OCP\EventDispatcher\IEventListener, 'Listener erfüllt Eventvertrag');
    $listener->handle(new Event());
    $assertSame([], $event->handlers(), 'fremde Events werden ignoriert');
    $listener->handle($event);
    $assertSame($handler, $event->handlers()['flz_data_protection'] ?? null, 'Handler wird am right-change-Event registriert');

    echo "DataProtection permission change handler tests passed\n";
}
