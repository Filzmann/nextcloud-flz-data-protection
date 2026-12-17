<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Db;

use DateTimeImmutable;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface;

/**
 * App-lokale Erweiterung des Kategorie-A-AdminAccess-Vertrags (flz_shared 0.4.0)
 * um die Datenschutz-Center-eigenen Abfragen auf derselben Tabelle
 * (flz_dp_admin_access, Schema unverändert): asOf-Historie für die
 * Selbstauskunft sowie Retention-Abfragen beendeter Adminfreigaben.
 */
interface DataProtectionAdminAccessHistoryRepositoryInterface extends TemporaryAdminAccessRepositoryInterface {
    public function historyForUidAsOf(string $uid, int $limit, DateTimeImmutable $asOf): array;

    public function endedBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array;

    public function findForUpdate(int $id): ?array;

    public function deleteIfActualEnd(int $id, DateTimeImmutable $actualEnd): bool;
}
