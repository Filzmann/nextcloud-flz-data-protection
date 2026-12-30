<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\PublicApi\V1;

use InvalidArgumentException;
use OCP\EventDispatcher\Event;

/**
 * Public V1 query for customer-local authorization of risk-sensitive features.
 *
 * The response deliberately contains no policy, customer, agreement or DPO data.
 */
final class ScopeAuthorizationQueryEvent extends Event {
    public const CONTRACT_VERSION = Contract::VERSION;
    public const FLZROOMS_SECRETARIAT_FOREIGN_BOOKING_INTERVENTION = 'flzrooms.secretariat_foreign_booking_intervention';

    private string $status = 'unanswered';

    public function __construct(
        private string $consumerAppId,
        private string $scopeId,
        private string $requestedContractVersion,
    ) {
        parent::__construct();
        foreach ([$consumerAppId, $scopeId, $requestedContractVersion] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Scope-Anfrage enthält einen leeren Vertragswert.');
            }
        }
    }

    public function consumerAppId(): string {
        return $this->consumerAppId;
    }

    public function scopeId(): string {
        return $this->scopeId;
    }

    public function requestedContractVersion(): string {
        return $this->requestedContractVersion;
    }

    public function status(): string {
        return $this->status;
    }

    public function isAuthorized(): bool {
        return $this->status === 'authorized';
    }

    public function respond(bool $authorized, string $providerContractVersion): void {
        if ($this->status !== 'unanswered') {
            return;
        }
        $this->status = $providerContractVersion === $this->requestedContractVersion
            ? ($authorized ? 'authorized' : 'denied')
            : 'incompatible';
    }
}
