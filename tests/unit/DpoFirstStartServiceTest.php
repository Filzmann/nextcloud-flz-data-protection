<?php

declare(strict_types=1);

namespace {
    use OCA\FlzDataProtection\Service\DpoFirstStartService;
    use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Service\GroupProvisioningService;
    use OCP\IAppConfig;
    use OCP\IGroup;
    use OCP\IGroupManager;

    final class DpFsAppConfig implements IAppConfig {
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

    final class DpFsGroup implements IGroup {
        public function __construct(private string $gid) {}
        public function getGID(): string { return $this->gid; }
    }

    final class DpFsGroupManager implements IGroupManager {
        /** @param array<string> $gids */
        public function __construct(public array $gids) {}
        public function get(string $gid): ?IGroup { return $this->groupExists($gid) ? new DpFsGroup($gid) : null; }
        public function search(string $search, ?int $limit = null, ?int $offset = null): array {
            return array_values(array_map(static fn(string $gid): IGroup => new DpFsGroup($gid), $this->gids));
        }
        public function isInGroup(string $uid, string $gid): bool { return false; }
        public function groupExists(string $gid): bool { return in_array($gid, $this->gids, true); }
        public function createGroup(string $gid): ?IGroup {
            if ($this->groupExists($gid)) return null;
            $this->gids[] = $gid;
            return new DpFsGroup($gid);
        }
    }

    function dpFsService(DpFsAppConfig $config, DpFsGroupManager $groups): DpoFirstStartService {
        return new DpoFirstStartService($config, $groups, new GroupProvisioningService($groups));
    }

    function dpExpect(bool $cond, string $message): void {
        if (!$cond) throw new RuntimeException($message);
    }

    function dpThrows(callable $fn, string $message): void {
        try { $fn(); } catch (DomainException) { return; }
        throw new RuntimeException($message . ' — erwartete DomainException wurde nicht geworfen.');
    }

    // 1) Ausgangszustand: Erststart offen, kanonische Gruppe fehlt
    $service = dpFsService(new DpFsAppConfig(), new DpFsGroupManager(['IT', 'Vorstand']));
    $state = $service->state();
    dpExpect($state['first_start_done'] === false, 'Ohne gespeicherten Erststart ist first_start_done false.');
    dpExpect($state['canonical_group'] === 'Datenschutzbeauftragte', 'Kanonische DPO-Gruppe ist Datenschutzbeauftragte.');
    dpExpect($state['canonical_exists'] === false, 'Kanonische Gruppe existiert anfangs nicht.');
    dpExpect($state['pinned_group'] === null, 'Anfangs ist keine Gruppe gepinnt.');
    dpExpect($state['effective_group'] === null, 'Ohne Pinne und kanonische Gruppe ist effective_group null.');
    dpExpect($state['groups'] === ['IT', 'Vorstand'], 'Vorhandene Gruppen werden gelistet.');

    // 2) Spawn legt kanonische Gruppe an, pinnt sie und schließt den Erststart ab
    $groups = new DpFsGroupManager(['IT', 'Vorstand']);
    $service = dpFsService(new DpFsAppConfig(), $groups);
    $result = $service->save(['mode' => 'spawn']);
    dpExpect($groups->groupExists('Datenschutzbeauftragte'), 'Spawn muss die kanonische Gruppe anlegen.');
    dpExpect($result['pinned_group'] === 'Datenschutzbeauftragte', 'Nach Spawn ist die kanonische Gruppe gepinnt.');
    dpExpect($result['first_start_done'] === true, 'Nach Spawn ist der Erststart abgeschlossen.');

    // 3) Erneuter Spawn ist idempotent
    $result = $service->save(['mode' => 'spawn']);
    dpExpect($result['first_start_done'] === true, 'Erneuter Spawn bleibt fehlerfrei.');

    // 4) Select pinnt vorhandene Gruppe ohne Spawn
    $groups2 = new DpFsGroupManager(['IT', 'Vorstand']);
    $service2 = dpFsService(new DpFsAppConfig(), $groups2);
    $result = $service2->save(['mode' => 'select', 'group_id' => 'Vorstand']);
    dpExpect($result['pinned_group'] === 'Vorstand', 'Select pinnt die gewählte vorhandene Gruppe.');
    dpExpect($result['first_start_done'] === true, 'Select schließt den Erststart ab.');
    dpExpect(!$groups2->groupExists('Datenschutzbeauftragte'), 'Select darf nicht spawnen.');

    // 5) Select mit fehlender/ungültiger Gruppe oder unbekannter Modus wird abgelehnt ohne State-Change
    $config3 = new DpFsAppConfig();
    $groups3 = new DpFsGroupManager(['IT']);
    $service3 = dpFsService($config3, $groups3);
    dpThrows(fn() => $service3->save(['mode' => 'select', 'group_id' => 'Ghost']), 'Select einer fehlenden Gruppe muss abgelehnt werden.');
    dpThrows(fn() => $service3->save(['mode' => 'select', 'group_id' => '../etc']), 'Select mit ungültigem Format muss abgelehnt werden.');
    dpThrows(fn() => $service3->save(['mode' => 'hack']), 'Unbekannter Modus muss abgelehnt werden.');
    dpExpect(($config3->values['dpo_group'] ?? '') === '', 'Nach abgelehnten saves darf nichts gepinnt sein.');
    dpExpect($service3->state()['first_start_done'] === false, 'Nach abgelehnten saves bleibt der Erststart offen.');

    // 6) Defer schließt ab ohne Pinne und ohne Spawn
    $result = $service3->save(['mode' => 'defer']);
    dpExpect($result['first_start_done'] === true, 'Defer schließt den Erststart ab.');
    dpExpect($result['pinned_group'] === null, 'Defer pinnt keine Gruppe.');
    dpExpect(!$groups3->groupExists('Datenschutzbeauftragte'), 'Defer darf nicht spawnen.');

    // 7) Fallback: kanonische Gruppe existiert ohne Pinne -> effective ist kanonisch, Erststart bleibt offen
    $service4 = dpFsService(new DpFsAppConfig(), new DpFsGroupManager(['IT', 'Datenschutzbeauftragte']));
    dpExpect($service4->state()['effective_group'] === 'Datenschutzbeauftragte', 'Ohne Pinne fällt effective_group auf die vorhandene kanonische Gruppe zurück.');
    dpExpect($service4->state()['first_start_done'] === false, 'Vorhandene kanonische Gruppe schließt den Erststart nicht implizit ab.');

    echo 'DpoFirstStartService tests passed' . PHP_EOL;
}
