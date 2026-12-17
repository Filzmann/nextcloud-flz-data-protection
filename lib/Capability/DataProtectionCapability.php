<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Capability;

use OCA\FlzDataProtection\Db\RiskScopeAuthorizationRepositoryInterface;
use OCP\Capabilities\ICapability;

/**
 * Veröffentlicht die Verfügbarkeit der Privacy-App als Capability.
 * Vertrag: ['flz_data_protection' => ['available' => true, 'dpo_configured' => bool]] —
 * Fachapps zeigen das Temp-Admin-Overlay nur bei available && dpo_configured
 * (siehe ADR 0004 zum app-lokalen temporären Admin-Vollzugriff).
 */
final class DataProtectionCapability implements ICapability {
    public function __construct(
        private RiskScopeAuthorizationRepositoryInterface $authorizations,
    ) {
    }

    public function getCapabilities(): array {
        return [
            'flz_data_protection' => [
                'available' => true,
                'dpo_configured' => $this->authorizations->hasConfirmedDpoAuthorization(),
            ],
        ];
    }
}
