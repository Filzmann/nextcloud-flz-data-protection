<?php

declare(strict_types=1);

namespace OCP {
    // Kein kanonisches Stub vorhanden: minimale Inline-Interfaces (vom Controller-Test ggf. schon deklariert).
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

    use OCA\FlzDataProtection\Listener\DemoContentStateChangedListener;
    use OCA\FlzDataProtection\Service\DataProtectionDemoPackService;
    use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
    use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\EventDispatcher\Event;

    // Final class: Status über den AppConfig-Fake beobachten statt über eine Subklasse.
    $config = new class implements \OCP\IAppConfig {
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
        public function getValueString(string $app, string $key, string $default = ''): string {
            return (string)($this->values[$app][$key] ?? $default);
        }
        public function setValueString(string $app, string $key, string $value): void {
            $this->values[$app][$key] = $value;
        }
        public function deleteKey(string $app, string $key): void {
            unset($this->values[$app][$key]);
        }
    };
    $users = new class implements \OCP\IUserManager {
        public function get(string $userId): ?\OCP\IUser { return null; }
        public function createUser(string $uid, string $password): ?\OCP\IUser { return null; }
    };
    $groups = new class implements \OCP\IGroupManager {
        public function isAdmin(string $uid): bool { return false; }
        public function isInGroup(string $uid, string $gid): bool { return false; }
        public function groupExists(string $gid): bool { return false; }
    };
    $pack = new DataProtectionDemoPackService(new DemoAccountProvisioningService($users, $groups, $config), $config);
    $listener = new DemoContentStateChangedListener($pack);

    $listener->handle(new DemoContentStateChangedEvent(true));
    if (!$pack->isActive()) {
        throw new RuntimeException('Der Listener muss den Event-Zielzustand auf setActive() abbilden.');
    }
    $listener->handle(new DemoContentStateChangedEvent(false));
    if ($pack->isActive()) {
        throw new RuntimeException('Der Listener muss den Event-Zielzustand false abbilden.');
    }

    $listener->handle(new Event());
    if ($pack->isActive()) {
        throw new RuntimeException('Fremde Events duerfen den Demo-Status nicht veraendern.');
    }

    echo 'FlzDataProtection demo content state listener tests passed' . PHP_EOL;
}
