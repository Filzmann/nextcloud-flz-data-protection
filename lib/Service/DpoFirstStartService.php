<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Service;

use DomainException;
use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Service\GroupProvisioningService;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * DPO-Erststart des Datenschutz-Centers (FLZ-DP-DPO-FIRSTSTART).
 *
 * Vertrag:
 * - Kanonische DPO-Gruppe ist `Datenschutzbeauftragte` (hier per Migration
 *   angelegt, sonst per flz_shared GroupProvisioningService gespawnt).
 *   App-lokale Pinne (AppConfig `dpo_group`) hat Vorrang; ohne Pinne gilt
 *   die kanonische Gruppe, sofern sie existiert (fail-closed: sonst keine
 *   effektive DPO-Gruppe).
 * - Modi: `select` (vorhandene Gruppe pinnen), `spawn` (kanonische Gruppe
 *   idempotent anlegen + pinnen), `defer` („Später einrichten“). Jeder
 *   Abschluss setzt `first_start_done`.
 * - Gruppen bleiben native Nextcloud-Gruppen; gespawnt wird ausschließlich
 *   die kanonische Gruppe.
 */
final class DpoFirstStartService
{
    public const CANONICAL_DPO_GROUP = 'Datenschutzbeauftragte';

    public function __construct(
        private IAppConfig $config,
        private IGroupManager $groups,
        private GroupProvisioningService $provisioning,
    ) {
    }

    public function firstStartDone(): bool
    {
        return $this->config->getValueBool(Application::APP_ID, 'first_start_done', false, true);
    }

    /**
     * @return array{first_start_done:bool, canonical_group:string, canonical_exists:bool,
     *   pinned_group:?string, effective_group:?string, groups:array<int,string>}
     */
    public function state(): array
    {
        $pinned = $this->config->getValueString(Application::APP_ID, 'dpo_group', '', true);

        return [
            'first_start_done' => $this->firstStartDone(),
            'canonical_group' => self::CANONICAL_DPO_GROUP,
            'canonical_exists' => $this->groups->groupExists(self::CANONICAL_DPO_GROUP),
            'pinned_group' => $pinned !== '' ? $pinned : null,
            'effective_group' => $this->effectiveGroup(),
            'groups' => $this->existingGroupIds(),
        ];
    }

    public function effectiveGroup(): ?string
    {
        $pinned = $this->config->getValueString(Application::APP_ID, 'dpo_group', '', true);
        if ($pinned !== '') {
            return $pinned;
        }

        return $this->groups->groupExists(self::CANONICAL_DPO_GROUP) ? self::CANONICAL_DPO_GROUP : null;
    }

    /**
     * @param array{mode?:string, group_id?:string} $payload
     * @return array{first_start_done:bool, canonical_group:string, canonical_exists:bool,
     *   pinned_group:?string, effective_group:?string, groups:array<int,string>, spawned:bool}
     * @throws DomainException bei unbekanntem Modus, fehlender/ungültiger Gruppe
     */
    public function save(array $payload): array
    {
        $mode = $payload['mode'] ?? '';
        $spawned = false;

        switch ($mode) {
            case 'spawn':
                $created = $this->provisioning->ensureGroups([self::CANONICAL_DPO_GROUP]);
                $spawned = in_array(self::CANONICAL_DPO_GROUP, $created, true);
                $this->setDpoGroup(self::CANONICAL_DPO_GROUP);
                break;
            case 'select':
                $groupId = trim((string)($payload['group_id'] ?? ''));
                if ($groupId === '' || !self::isValidGroupId($groupId)) {
                    throw new DomainException('Die gewählte DPO-Gruppe ist kein gültiger Gruppenname.');
                }
                if ($this->groups->get($groupId) === null) {
                    throw new DomainException('Die gewählte DPO-Gruppe existiert nicht.');
                }
                $this->setDpoGroup($groupId);
                break;
            case 'defer':
                break;
            default:
                throw new DomainException('Unbekannter Erststart-Modus für die DPO-Rolle.');
        }

        $this->config->setValueBool(Application::APP_ID, 'first_start_done', true, true);

        return $this->state() + ['spawned' => $spawned];
    }

    private function setDpoGroup(string $groupId): void
    {
        $this->config->setValueString(Application::APP_ID, 'dpo_group', $groupId, true);
    }

    /** @return array<int,string> */
    private function existingGroupIds(): array
    {
        $ids = [];
        foreach ($this->groups->search('') as $group) {
            $ids[] = $group->getGID();
        }
        sort($ids);

        return $ids;
    }

    private static function isValidGroupId(string $groupId): bool
    {
        return preg_match('/^[^\\\\\/\x00-\x1f]{1,64}$/u', $groupId) === 1;
    }
}
