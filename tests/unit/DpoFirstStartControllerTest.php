<?php

declare(strict_types=1);

namespace {
    use OCA\FlzDataProtection\Controller\DpoFirstStartController;
    use OCA\FlzDataProtection\Service\DpoFirstStartService;
    use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Service\GroupProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserSession;
    use Psr\Log\LoggerInterface;

    final class DpFsCtlUser implements IUser {
        public function __construct(private string $uid) {}
        public function getUID(): string { return $this->uid; }
    }

    final class DpFsCtlSession implements IUserSession {
        public function __construct(private ?string $uid) {}
        public function getUser(): ?IUser { return $this->uid === null ? null : new DpFsCtlUser($this->uid); }
    }

    final class DpFsCtlAppConfig implements IAppConfig {
        public array $values = [];
        public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array { return $this->values[$key] ?? $default; }
        public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string { return (string)($this->values[$key] ?? $default); }
        public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool { return (bool)($this->values[$key] ?? $default); }
        public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int { return (int)($this->values[$key] ?? $default); }
        public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void { $this->values[$key] = $value; }
        public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void { $this->values[$key] = $value; }
    }

    final class DpFsCtlGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class DpFsCtlGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(public array $gids, private string $adminUid = 'admin') {}
        public function isAdmin(string $uid): bool { return $uid === $this->adminUid; }
        public function get(string $gid): ?IGroup { return $this->groupExists($gid) ? new DpFsCtlGroup($gid) : null; }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new DpFsCtlGroup($gid), $this->gids));
        }
        public function isInGroup(string $uid, string $gid): bool { return false; }
        public function groupExists(string $gid): bool { return in_array($gid, $this->gids, true); }
        public function createGroup(string $gid): ?IGroup {
            if ($this->groupExists($gid)) return null;
            $this->gids[] = $gid;
            return new DpFsCtlGroup($gid);
        }
    }

    final class DpFsCtlLogger implements LoggerInterface {
        public array $errors = [];
        public function emergency($message, array $context = []): void {}
        public function alert($message, array $context = []): void {}
        public function critical($message, array $context = []): void {}
        public function error($message, array $context = []): void { $this->errors[] = $message; }
        public function warning($message, array $context = []): void {}
        public function notice($message, array $context = []): void {}
        public function info($message, array $context = []): void {}
        public function debug($message, array $context = []): void {}
        public function log($level, $message, array $context = []): void {}
    }

    function dpCtl(string $uid, DpFsCtlAppConfig $config, DpFsCtlGroupManager $groups): DpoFirstStartController {
        $service = new DpoFirstStartService($config, $groups, new GroupProvisioningService($groups));
        return new DpoFirstStartController(
            new class implements IRequest {},
            $service,
            new DpFsCtlSession($uid),
            $groups,
            new DpFsCtlLogger(),
        );
    }

    function dpCtlExpect(bool $cond, string $message): void {
        if (!$cond) throw new RuntimeException($message);
    }

    // 1) GET als Nicht-Admin -> 403
    $config = new DpFsCtlAppConfig();
    $groups = new DpFsCtlGroupManager(['IT']);
    $response = dpCtl('user', $config, $groups)->get();
    dpCtlExpect($response->getStatus() === 403, 'GET als Nicht-Admin muss 403 liefern.');

    // 2) GET als Admin -> 200 mit State
    $config = new DpFsCtlAppConfig();
    $groups = new DpFsCtlGroupManager(['IT']);
    $response = dpCtl('admin', $config, $groups)->get();
    dpCtlExpect($response->getStatus() === 200, 'GET als Admin muss 200 liefern.');
    $data = $response->getData();
    dpCtlExpect($data['ok'] === true, 'GET muss ok=true liefern.');
    dpCtlExpect($data['setup']['canonical_group'] === 'Datenschutzbeauftragte', 'GET liefert die kanonische DPO-Gruppe.');
    dpCtlExpect($data['setup']['first_start_done'] === false, 'GET zeigt offenen Erststart.');

    // 3) POST als Nicht-Admin -> 403, kein State-Change
    $config = new DpFsCtlAppConfig();
    $groups = new DpFsCtlGroupManager(['IT']);
    $response = dpCtl('user', $config, $groups)->save('spawn');
    dpCtlExpect($response->getStatus() === 403, 'POST als Nicht-Admin muss 403 liefern.');
    dpCtlExpect(!$groups->groupExists('Datenschutzbeauftragte'), 'Deny darf nichts spawnen.');
    dpCtlExpect(($config->values['first_start_done'] ?? false) === false, 'Deny darf first_start_done nicht setzen.');

    // 4) POST als Admin mit spawn -> 200, Gruppe gespawnt + gepinnt
    $config = new DpFsCtlAppConfig();
    $groups = new DpFsCtlGroupManager(['IT']);
    $response = dpCtl('admin', $config, $groups)->save('spawn');
    dpCtlExpect($response->getStatus() === 200, 'POST spawn als Admin muss 200 liefern.');
    $data = $response->getData();
    dpCtlExpect($data['setup']['pinned_group'] === 'Datenschutzbeauftragte', 'Spawn pinnt die kanonische Gruppe.');
    dpCtlExpect($data['setup']['first_start_done'] === true, 'Spawn schließt den Erststart ab.');
    dpCtlExpect($groups->groupExists('Datenschutzbeauftragte'), 'Spawn legt die kanonische Gruppe an.');

    // 5) POST mit ungültigem Modus -> 400, kein State-Change
    $config = new DpFsCtlAppConfig();
    $groups = new DpFsCtlGroupManager(['IT']);
    $response = dpCtl('admin', $config, $groups)->save('hack');
    dpCtlExpect($response->getStatus() === 400, 'Ungültiger Modus muss 400 liefern.');
    dpCtlExpect(($config->values['first_start_done'] ?? false) === false, 'Rejected darf first_start_done nicht setzen.');

    echo 'DpoFirstStartController tests passed' . PHP_EOL;
}
