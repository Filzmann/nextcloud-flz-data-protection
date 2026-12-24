<?php

declare(strict_types=1);

namespace OCP {
    // Kein kanonisches Stub vorhanden: minimale Inline-Interfaces ( vom Controller-Test ggf. schon deklariert).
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

    use OCA\FlzDataProtection\Service\DataProtectionDemoPackService;
    use OCA\FlzDataProtection\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserManager;

    final class PackFakeAppConfig implements IAppConfig {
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

    final class PackFakeUser implements IUser {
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

    final class PackFakeUserManager implements IUserManager {
        /** @var array<string, PackFakeUser> */
        public array $users = [];
        public function get(string $userId): ?IUser {
            $user = $this->users[$userId] ?? null;
            return $user === null || $user->deleted ? null : $user;
        }
        public function createUser(string $uid, string $password): ?IUser {
            $user = new PackFakeUser($uid);
            $this->users[$uid] = $user;
            return $user;
        }
    }

    final class PackFakeGroup implements IGroup {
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

    final class PackFakeGroupManager implements IGroupManager {
        /** @var array<string, PackFakeGroup> */
        public array $groups = [];
        public function get(string $gid): ?IGroup {
            $group = $this->groups[$gid] ?? null;
            return $group === null || $group->deleted ? null : $group;
        }
        public function createGroup(string $gid): ?IGroup {
            $group = new PackFakeGroup($gid);
            $this->groups[$gid] = $group;
            return $group;
        }
        public function isAdmin(string $uid): bool { return false; }
        public function isInGroup(string $uid, string $gid): bool {
            return isset($this->groups[$gid]) && $this->groups[$gid]->inGroup($this->users[$uid] ?? throw new \InvalidArgumentException($uid));
        }
        public function groupExists(string $gid): bool {
            return isset($this->groups[$gid]) && !$this->groups[$gid]->deleted;
        }
    }

    $config = new PackFakeAppConfig();
    $users = new PackFakeUserManager();
    $groups = new PackFakeGroupManager();
    // Fremde Daten, die der Demo-Pack niemals anrühren darf.
    $foreignUser = $users->createUser('real-user', 'secret');
    $foreignGroup = $groups->createGroup('fremde-gruppe');
    $foreignGroup->addUser($foreignUser);

    $pack = new DataProtectionDemoPackService(
        new DemoAccountProvisioningService($users, $groups, $config),
        $config,
    );

    if (!$pack instanceof DemoContentPackInterface) {
        throw new RuntimeException('DataProtectionDemoPackService muss den gemeinsamen Demo-Content-Vertrag V1 implementieren.');
    }
    if ($pack->packId() !== 'flz_data_protection-demo') {
        throw new RuntimeException('Die Pack-ID muss stabil "flz_data_protection-demo" sein.');
    }
    if ($pack->isActive()) {
        throw new RuntimeException('Ohne Installation darf der Demo-Content nicht aktiv gemeldet werden.');
    }

    $pack->setActive(true);
    if (!$pack->isActive() || $config->getValueBool('flz_data_protection', 'demo_content_active', false) !== true) {
        throw new RuntimeException('setActive(true) muss den app-eigenen AppConfig-Status setzen.');
    }
    $pack->setActive(false);
    if ($pack->isActive()) {
        throw new RuntimeException('setActive(false) muss den app-eigenen AppConfig-Status zuruecksetzen.');
    }

    $installed = $pack->install();
    if (($installed['groups'] ?? []) !== ['flz-demo-datenschutz']) {
        throw new RuntimeException('install() muss die Demo-Gruppe flz-demo-datenschutz anlegen.');
    }
    foreach (['flz-demo-dp-subject', 'flz-demo-dp-officer'] as $uid) {
        if ($users->get($uid) === null) {
            throw new RuntimeException("Demokonto {$uid} fehlt nach der Installation.");
        }
    }
    if (!$pack->isActive()) {
        throw new RuntimeException('Nach install() muss der Demo-Content aktiv gemeldet werden.');
    }

    $cleaned = $pack->cleanup();
    if (($cleaned['deletedUsers'] ?? 0) !== 2 || ($cleaned['deletedGroups'] ?? 0) !== 0) {
        throw new RuntimeException('cleanup() muss beide Demokonten entfernen; die nie angelegte Demo-Gruppe wird nicht gelöscht.');
    }
    foreach (['flz-demo-dp-subject', 'flz-demo-dp-officer'] as $uid) {
        if ($users->get($uid) !== null) {
            throw new RuntimeException("Demokonto {$uid} wurde nicht entfernt.");
        }
    }
    if ($groups->get('flz-demo-datenschutz') !== null) {
        throw new RuntimeException('Die Demo-Gruppe darf nach cleanup() nicht existieren (nie automatisch angelegt).');
    }
    if ($users->get('real-user') === null || $foreignUser->deleted) {
        throw new RuntimeException('Fremde Konten duerfen durch das Cleanup niemals entfernt werden.');
    }
    if ($groups->get('fremde-gruppe') === null || $foreignGroup->deleted || !$foreignGroup->inGroup($foreignUser)) {
        throw new RuntimeException('Fremde Gruppen duerfen durch das Cleanup niemals entfernt oder geleert werden.');
    }
    if ($pack->isActive()) {
        throw new RuntimeException('Nach cleanup() darf der Demo-Content nicht mehr aktiv gemeldet werden.');
    }

    $again = $pack->cleanup();
    if (($again['deletedUsers'] ?? 1) !== 0 || ($again['deletedGroups'] ?? 1) !== 0) {
        throw new RuntimeException('Ein wiederholtes cleanup() muss idempotent sein und nichts weiter entfernen.');
    }
    if ($users->get('real-user') === null || $groups->get('fremde-gruppe') === null) {
        throw new RuntimeException('Auch das idempotente Cleanup darf Fremddaten nicht beruehren.');
    }

    echo 'FlzDataProtection demo pack cleanup tests passed' . PHP_EOL;
}
