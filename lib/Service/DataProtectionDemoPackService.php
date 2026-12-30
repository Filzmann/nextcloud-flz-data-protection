<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Service;

use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
use OCP\IAppConfig;

/**
 * Zweck: Stellt den synthetischen Demo-Content des Datenschutz-Centers bereit — die
 * Demo-Gruppen Stab-QMB und PFK (reale Rollengruppen) mit zwei Demokonten, die in Self-Service- und
 * Admin-Ansichten als synthetische Demo-Subjekte sichtbar werden.
 * Vertrag: Demo-Content-Vertrag V1 (DC-01). install()/cleanup() wirken ausschliesslich
 * auf die über die gemeinsame Suite-Demokonto-Registry registrierten Demokonten und
 * Demo-Gruppen dieses Packs; setActive() setzt nur den app-eigenen AppConfig-Status.
 * Das Pack schreibt bewusst keine Audit-, Retention- oder Adminfreigabe-Einträge.
 * Fremde Konten und read-only LDAP-Gruppen werden vom Provisioning-Preflight vor
 * jeder Änderung abgewiesen; cleanup() ist idempotent und fasst Fremddaten nie an.
 */
final class DataProtectionDemoPackService implements DemoContentPackInterface {
    public const PACK_ID = 'flz_data_protection-demo';
    // Reale Rollengruppen statt Demo-Gruppe, damit sie produktiv weiterverwendet werden.
    public const DEMO_GROUP_OFFICER = 'Stab-QMB';
    public const DEMO_GROUP_SUBJECT = 'PFK';
    private const ACTIVE_KEY = 'demo_content_active';

    public function __construct(
        private DemoAccountProvisioningService $accounts,
        private IAppConfig $config,
    ) {}

    public function packId(): string {
        return self::PACK_ID;
    }

    /** @return list<array{uid:string,displayName:string,groups:list<string>}> */
    private static function fixtures(): array {
        return [
            [
                'uid' => 'flz-demo-dp-subject',
                'displayName' => 'Demo-Betroffene Person Datenschutz',
                'groups' => [self::DEMO_GROUP_SUBJECT],
            ],
            [
                'uid' => 'flz-demo-dp-officer',
                'displayName' => 'Demo-Datenschutzkoordinator',
                'groups' => [self::DEMO_GROUP_OFFICER],
            ],
        ];
    }

    /** @return array{packId:string,accounts:array,groups:list<string>} */
    public function install(): array {
        $accounts = $this->accounts->provision(self::PACK_ID, self::fixtures());
        $this->setActive(true);
        return ['packId' => self::PACK_ID, 'accounts' => $accounts, 'groups' => [self::DEMO_GROUP_OFFICER, self::DEMO_GROUP_SUBJECT]];
    }

    /**
     * Entfernt die registrierten Demokonten und die Demo-Gruppe des Packs vollständig.
     * Idempotent; Fremddaten werden weder hier noch im Provisioning-Service angefasst.
     *
     * @return array{packId:string,deletedUsers:int,deletedGroups:int,keptGroups:list<string>}
     */
    public function cleanup(): array {
        $accounts = $this->accounts->cleanup(self::PACK_ID);
        $this->setActive(false);
        return ['packId' => self::PACK_ID] + $accounts;
    }

    public function isActive(): bool {
        return $this->config->getValueBool(Application::APP_ID, self::ACTIVE_KEY, false);
    }

    public function setActive(bool $active): void {
        $this->config->setValueBool(Application::APP_ID, self::ACTIVE_KEY, $active);
    }
}
