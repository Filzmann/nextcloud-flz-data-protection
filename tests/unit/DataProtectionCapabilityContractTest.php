<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Capability\DataProtectionCapability;
use OCA\FlzDataProtection\Db\RiskScopeAuthorizationRepositoryInterface;
use OCP\Capabilities\ICapability;

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};

$repository = new class implements RiskScopeAuthorizationRepositoryInterface {
    public bool $confirmedDpo = false;
    public function latest(string $scopeId): ?array {
        return null;
    }
    public function history(string $scopeId): array {
        return [];
    }
    public function appendIfCurrent(array $configuration, int $expectedRevision): array {
        throw new DomainException('Nicht relevant für diesen Vertrag.');
    }
    public function hasConfirmedDpoAuthorization(): bool {
        return $this->confirmedDpo;
    }
};

$capability = new DataProtectionCapability($repository);
if (!$capability instanceof ICapability) {
    throw new RuntimeException('DataProtectionCapability muss das native ICapability implementieren.');
}

// Negativfall: keine bestätigte DPO-Autorisierung vorhanden.
$assertSame(false, $repository->confirmedDpo, 'Testvorbedingung verletzt.');
$withoutDpo = $capability->getCapabilities();
$assertSame(['flz_data_protection' => ['available' => true, 'dpo_configured' => false]], $withoutDpo, 'Ohne bestätigte DPO-Autorisierung muss dpo_configured false sein.');

// Positivfall: mindestens eine bestätigte DPO-Autorisierung vorhanden.
$repository->confirmedDpo = true;
$withDpo = $capability->getCapabilities();
$assertSame(['flz_data_protection' => ['available' => true, 'dpo_configured' => true]], $withDpo, 'Mit bestätigter DPO-Autorisierung muss dpo_configured true sein.');

echo "Data protection capability contract passed.\n";
