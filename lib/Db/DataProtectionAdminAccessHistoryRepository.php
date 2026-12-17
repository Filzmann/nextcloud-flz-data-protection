<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Db;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\DbTemporaryAdminAccessRepository;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * App-lokale Ergänzung des Kategorie-A-AdminAccess-Repositories (ADR 0004,
 * flz_shared 0.4.0): Der Kern-Stack (replaceActive/revokeActive/activeFor/
 * history/historyForUid) wird an das geteilte DbTemporaryAdminAccessRepository
 * delegiert; nur die app-eigenen Abfragen auf derselben Tabelle
 * (flz_dp_admin_access, Schema unverändert) bleiben hier lokal.
 */
final class DataProtectionAdminAccessHistoryRepository implements DataProtectionAdminAccessHistoryRepositoryInterface {
    private const TABLE = 'flz_dp_admin_access';
    private const COLUMNS = ['id', 'target_uid', 'granted_by', 'starts_at', 'ends_at', 'revoked_at', 'revoked_by', 'created_at'];

    private DbTemporaryAdminAccessRepository $delegate;

    public function __construct(private IDBConnection $db, private ?\OCP\Lock\ILockingProvider $locking = null) {
        $this->delegate = new DbTemporaryAdminAccessRepository($db, self::TABLE, $this->locking);
    }

    public function replaceActive(string $targetUid, string $grantedBy, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): array {
        return $this->delegate->replaceActive($targetUid, $grantedBy, $startsAt, $endsAt);
    }

    public function revokeActive(string $targetUid, string $revokedBy, DateTimeImmutable $revokedAt): bool {
        return $this->delegate->revokeActive($targetUid, $revokedBy, $revokedAt);
    }

    public function activeFor(string $targetUid, DateTimeImmutable $at): ?array {
        return $this->delegate->activeFor($targetUid, $at);
    }

    public function history(): array {
        return $this->delegate->history();
    }

    public function historyForUid(string $uid, int $limit): array {
        return $this->delegate->historyForUid($uid, $limit);
    }

    public function historyForUidAsOf(string $uid, int $limit, DateTimeImmutable $asOf): array {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...self::COLUMNS)
            ->from(self::TABLE)
            ->where($qb->expr()->orX(
                $qb->expr()->eq('target_uid', $qb->createNamedParameter($uid, IQueryBuilder::PARAM_STR)),
                $qb->expr()->eq('granted_by', $qb->createNamedParameter($uid, IQueryBuilder::PARAM_STR)),
                $qb->expr()->eq('revoked_by', $qb->createNamedParameter($uid, IQueryBuilder::PARAM_STR)),
            ))
            ->andWhere($qb->expr()->lte('created_at', $qb->createNamedParameter($asOf, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)))
            ->orderBy('created_at', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map([$this, 'mapRow'], $rows);
    }

    public function endedBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...self::COLUMNS)
            ->from(self::TABLE)
            ->where($qb->expr()->orX(
                $qb->expr()->lte('revoked_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)),
                $qb->expr()->andX(
                    $qb->expr()->isNull('revoked_at'),
                    $qb->expr()->lte('ends_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)),
                ),
            ))
            ->orderBy('ends_at', 'ASC')
            ->addOrderBy('id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map([$this, 'mapRow'], $rows);
    }

    public function findForUpdate(int $id): ?array {
        $qb = $this->db->getQueryBuilder();
        $query = $qb->select(...self::COLUMNS)
            ->from(self::TABLE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
        $this->lockForUpdate($query);
        $row = $query->executeQuery()->fetchAssociative();
        return $row === false ? null : $this->mapRow($row);
    }

    public function deleteIfActualEnd(int $id, DateTimeImmutable $actualEnd): bool {
        $qb = $this->db->getQueryBuilder();
        return $qb->delete(self::TABLE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->orX(
                $qb->expr()->eq('revoked_at', $qb->createNamedParameter($actualEnd, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)),
                $qb->expr()->andX(
                    $qb->expr()->isNull('revoked_at'),
                    $qb->expr()->eq('ends_at', $qb->createNamedParameter($actualEnd, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)),
                ),
            ))
            ->executeStatement() > 0;
    }

    private function mapRow(array $row): array {
        return [
            'id' => (int)$row['id'],
            'targetUid' => (string)$row['target_uid'],
            'grantedBy' => (string)$row['granted_by'],
            'startsAt' => $this->date($row['starts_at']),
            'endsAt' => $this->date($row['ends_at']),
            'revokedAt' => $row['revoked_at'] === null ? null : $this->date($row['revoked_at']),
            'revokedBy' => $row['revoked_by'] === null ? null : (string)$row['revoked_by'],
            'createdAt' => $this->date($row['created_at']),
        ];
    }

    private function date(mixed $value): DateTimeImmutable {
        return $value instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($value)
            : new DateTimeImmutable((string)$value, new DateTimeZone('UTC'));
    }

    /**
     * SELECT ... FOR UPDATE nur auf Plattformen mit Row-Locking; SQLite
     * unterstützt kein FOR UPDATE und würde sonst die Transaktion brechen.
     */
    private function lockForUpdate(\OCP\DB\QueryBuilder\IQueryBuilder $query): void {
        if (!method_exists($query, 'forUpdate') || !method_exists($this->db, 'getDatabasePlatform')) {
            return;
        }
        $platform = $this->db->getDatabasePlatform();
        if ($platform instanceof \Doctrine\DBAL\Platforms\SqlitePlatform) {
            return;
        }
        $query->forUpdate();
    }
}
