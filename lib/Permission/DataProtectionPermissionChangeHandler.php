<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Permission;

use DomainException;
use OCA\FlzDataProtection\Service\PermissionAssignmentsService;
use OCA\FlzPermissionMatrix\PublicApi\V1\DetailedPermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandlerDescriptor;

/**
 * Schreib-Durchreichung für die Berechtigungsmatrix (right-change).
 *
 * Native Ablage: `permission_assignments_v1` in AppConfig (Recht -> Gruppenliste).
 * grant/revoke schreibt ausschließlich diese native Liste über
 * PermissionAssignmentsService::setGroupAssigned(); die native Schutzregel, dass jedes
 * Recht mindestens eine Gruppe behält, bleibt erhalten. Base grant/revoke ohne
 * Permission-Key ist nicht eindeutig und wird abgelehnt.
 */
final class DataProtectionPermissionChangeHandler implements DetailedPermissionChangeHandler
{
    public function __construct(
        private PermissionAssignmentsService $assignments,
    ) {
    }

    public function descriptor(): PermissionChangeHandlerDescriptor
    {
        return new PermissionChangeHandlerDescriptor('flz_data_protection', 'Datenschutz-Center', '1.0', ['right-change']);
    }

    public function supports(string $objectType, string $object, string $appId): bool
    {
        return $appId === 'flz_data_protection';
    }

    public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool
    {
        return $appId === 'flz_data_protection' && $this->assignments->isKnown($permission);
    }

    public function grant(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function revoke(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        return $this->assignments->setGroupAssigned($permission, $group, true);
    }

    public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        return $this->assignments->setGroupAssigned($permission, $group, false);
    }
}
