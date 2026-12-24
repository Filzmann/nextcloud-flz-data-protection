<?php

declare(strict_types=1);

namespace OCP {
    // Kein kanonisches Stub vorhanden: minimale Inline-Interfaces.
    if (!interface_exists(IGroup::class)) {
        interface IGroup {
            public function getGID(): string;
            public function canAddUser(): bool;
            public function canRemoveUser(): bool;
            public function addUser(IUser $user): void;
            public function removeUser(IUser $user): void;
            public function inGroup(IUser $user): bool;
            public function getUsers(): array;
            public function delete(): bool;
        }
    }
    if (!interface_exists(IUserManager::class)) {
        interface IUserManager {
            public function get(string $userId): ?IUser;
            public function createUser(string $uid, string $password): ?IUser;
        }
    }
}

namespace OCA\FlzDataProtection\AppInfo {
    if (!class_exists(Application::class, false)) {
        final class Application { public const APP_ID = 'flz_data_protection'; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDataProtection\Controller\DemoAdminController;
    use OCA\FlzDataProtection\Service\DataProtectionDemoPackService;
    use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserManager;
    use OCP\IUserSession;
    use Psr\Log\LoggerInterface;

    final class FakeAppConfig implements IAppConfig {
        /** @var array<string, array<string, mixed>> */
        public array $values = [];
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array {
            return (array)($this->values[$appId][$key] ?? $default);
        }
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool {
            return (bool)($this->values[$appId][$key] ?? $default);
        }
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void {
            $this->values[$appId][$key] = $value;
        }
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void {
            $this->values[$appId][$key] = $value;
        }
        // Erweiterungen für die JSON-basierte Suite-Demokonto-Registry.
        public function getValueString(string $app, string $key, string $default = ''): string {
            return (string)($this->values[$app][$key] ?? $default);
        }
        public function setValueString(string $app, string $key, string $value): void {
            $this->values[$app][$key] = $value;
        }
        public function deleteKey(string $app, string $key): void {
            unset($this->values[$app][$key]);
        }
    }

    final class FakeUser implements IUser {
        public bool $deleted = false;
        public function __construct(public string $uid) {}
        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): string { return 'Database'; }
        public function canChangePassword(): bool { return true; }
        public function canChangeDisplayName(): bool { return true; }
        public function setPassword(string $password): bool { return true; }
        public function setDisplayName(string $displayName): void {}
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class FakeUserManager implements IUserManager {
        /** @var array<string, FakeUser> */
        public array $users = [];
        public bool $throwOnGet = false;
        public function get(string $userId): ?IUser {
            if ($this->throwOnGet) throw new \RuntimeException('SQL password=synthetic-secret');
            $user = $this->users[$userId] ?? null;
            return $user === null || $user->deleted ? null : $user;
        }
        public function createUser(string $uid, string $password): ?IUser {
            $user = new FakeUser($uid);
            $this->users[$uid] = $user;
            return $user;
        }
    }

    final class FakeGroup implements IGroup {
        /** @var array<string, IUser> */
        public array $members = [];
        public bool $deleted = false;
        public function __construct(public string $gid) {}
        public function getGID(): string { return $this->gid; }
        public function canAddUser(): bool { return true; }
        public function canRemoveUser(): bool { return true; }
        public function addUser(IUser $user): void { $this->members[$user->getUID()] = $user; }
        public function removeUser(IUser $user): void { unset($this->members[$user->getUID()]); }
        public function inGroup(IUser $user): bool { return isset($this->members[$user->getUID()]); }
        public function getUsers(): array { return array_values($this->members); }
        public function delete(): bool { $this->deleted = true; return true; }
    }

    final class FakeGroupManager implements IGroupManager {
        /** @var array<string, FakeGroup> */
        public array $groups = [];
        public bool $admin = true;
        public function get(string $gid): ?IGroup {
            $group = $this->groups[$gid] ?? null;
            return $group === null || $group->deleted ? null : $group;
        }
        public function createGroup(string $gid): ?IGroup {
            $group = new FakeGroup($gid);
            $this->groups[$gid] = $group;
            return $group;
        }
        public function isAdmin(string $uid): bool { return $this->admin && $uid === 'admin-test'; }
        public function isInGroup(string $uid, string $gid): bool { return false; }
        public function groupExists(string $gid): bool {
            return isset($this->groups[$gid]) && !$this->groups[$gid]->deleted;
        }
    }

    final class FakeLogger implements LoggerInterface {
        /** @var array<int, array{message: string|\Stringable, context: array}> */
        public array $errors = [];
        public function error(string|\Stringable $message, array $context = []): void {
            $this->errors[] = compact('message', 'context');
        }
        public function emergency(string|\Stringable $message, array $context = []): void {}
        public function alert(string|\Stringable $message, array $context = []): void {}
        public function critical(string|\Stringable $message, array $context = []): void {}
        public function warning(string|\Stringable $message, array $context = []): void {}
        public function notice(string|\Stringable $message, array $context = []): void {}
        public function info(string|\Stringable $message, array $context = []): void {}
        public function debug(string|\Stringable $message, array $context = []): void {}
        public function log(mixed $level, string|\Stringable $message, array $context = []): void {}
    }

    $request = new class implements IRequest {};
    $session = new class implements IUserSession {
        public function getUser(): ?IUser {
            return new class implements IUser {
                public function getUID(): string { return 'admin-test'; }
                public function getBackendClassName(): string { return 'Database'; }
                public function canChangePassword(): bool { return true; }
                public function canChangeDisplayName(): bool { return true; }
                public function setPassword(string $password): bool { return true; }
                public function setDisplayName(string $displayName): void {}
                public function delete(): bool { return true; }
            };
        }
    };
    $config = new FakeAppConfig();
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $logger = new FakeLogger();
    $demoPack = new DataProtectionDemoPackService(new DemoAccountProvisioningService($users, $groups, $config), $config);
    $controller = new DemoAdminController($request, $session, $groups, $demoPack, $logger);

    $unconfirmed = $controller->cleanup(false);
    if ($unconfirmed->getStatus() !== 400 || $users->users !== []) {
        throw new RuntimeException('Ein unbestaetigtes Demo-Cleanup muss ohne Mutation mit HTTP 400 abgewiesen werden.');
    }

    $controller->install(true);
    if (count($users->users) !== 2 || $groups->get('flz-demo-datenschutz') !== null) {
        throw new RuntimeException('Die Installation muss Demokonten anlegen, die Demo-Gruppe aber nur vorschlagen (nicht anlegen).');
    }

    $confirmed = $controller->cleanup(true);
    if ($confirmed->getStatus() !== 200 || ($confirmed->getData()['result']['deletedUsers'] ?? 0) !== 2) {
        throw new RuntimeException('Ein bestaetigtes Admin-Cleanup muss beide Demokonten entfernen.');
    }

    foreach (['true', '1', 1, null] as $manipulatedConfirmation) {
        $manipulated = $controller->cleanup($manipulatedConfirmation);
        if ($manipulated->getStatus() !== 400) {
            throw new RuntimeException('Nur das JSON-Boolean true darf das Demo-Cleanup bestaetigen.');
        }
    }

    $groups->admin = false;
    $forbidden = $controller->cleanup(true);
    if ($forbidden->getStatus() !== 403) {
        throw new RuntimeException('Ein bestaetigtes Nicht-Admin-Cleanup muss mit HTTP 403 abgewiesen werden.');
    }
    $forbiddenInstall = $controller->install(true);
    if ($forbiddenInstall->getStatus() !== 403) {
        throw new RuntimeException('Eine Nicht-Admin-Installation muss mit HTTP 403 abgewiesen werden.');
    }

    $groups->admin = true;
    // Pack erneut aufsetzen, damit die Registry wieder Demokonten enthält; erst dann
    // den internen Fehler im User-Lookup auslösen.
    $controller->install(true);
    $users->throwOnGet = true;
    $failed = $controller->cleanup(true);
    if ($failed->getStatus() !== 500 || ($failed->getData()['error'] ?? '') !== 'Demo-Daten konnten nicht entfernt werden.') {
        throw new RuntimeException('Interne Demo-Fehler muessen ohne technische Details als generische HTTP-500-Antwort erscheinen.');
    }
    if (str_contains(json_encode($failed->getData()), 'synthetic-secret') || count($logger->errors) !== 1) {
        throw new RuntimeException('Interne Fehlermeldungen duerfen nur im Serverlog und nie in der API-Antwort landen.');
    }

    $unconfirmedInstall = $controller->install(false);
    if ($unconfirmedInstall->getStatus() !== 400) {
        throw new RuntimeException('Eine unbestaetigte Demo-Installation muss mit HTTP 400 abgewiesen werden.');
    }

    echo 'FlzDataProtection demo admin cleanup controller tests passed' . PHP_EOL;
}
