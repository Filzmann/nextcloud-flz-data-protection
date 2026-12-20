<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Db;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DomainException;
use OCP\DB\Exception as DatabaseException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Append-only Ablage der Post-Restore-Revalidierung. Es gibt bewusst keinen
 * Update- oder Löschpfad: der Nachweis bleibt revisionsgesichert erhalten.
 */
final class RetentionRestoreRevalidationRepository implements RetentionRestoreRevalidationRepositoryInterface {
    private const TABLE = 'flz_dp_retention_restore';

    public function __construct(private IDBConnection $db) {}

    public function latest(): ?array {
        $qb = $this->db->getQueryBuilder();
        $row = $qb->select('*')
            ->from(self::TABLE)
            ->orderBy('revision', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : $this->mapRow($row);
    }

    public function history(): array {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('*')
            ->from(self::TABLE)
            ->orderBy('revision', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map([$this, 'mapRow'], $rows);
    }

    public function appendIfCurrent(array $record, int $expectedRevision): array {
        $actualRevision = (int)($this->latest()['revision'] ?? 0);
        if ($actualRevision !== $expectedRevision) {
            throw new DomainException('Die Wiederherstellungs-Revalidierung wurde zwischenzeitlich geändert.');
        }

        $row = [...$record, 'revision' => $expectedRevision + 1];
        try {
            $qb = $this->db->getQueryBuilder();
            $qb->insert(self::TABLE);
            foreach ($this->columns($row) as $column => [$value, $type]) {
                $qb->setValue($column, $qb->createPositionalParameter($value, $type));
            }
            $qb->executeStatement();
        } catch (DatabaseException $error) {
            if ($error->getReason() === DatabaseException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
                throw new DomainException('Die Wiederherstellungs-Revalidierung wurde zwischenzeitlich geändert.', 0, $error);
            }
            throw $error;
        }

        return $row;
    }

    /** @return array<string, array{0:mixed,1:int}> */
    private function columns(array $row): array {
        return [
            'revision' => [$row['revision'], IQueryBuilder::PARAM_INT],
            'result' => [$row['result'], IQueryBuilder::PARAM_STR],
            'checks' => [$row['checks'], IQueryBuilder::PARAM_STR],
            'blockers' => [$row['blockers'], IQueryBuilder::PARAM_STR],
            'activation_revision' => [$row['activationRevision'], IQueryBuilder::PARAM_INT],
            'expired_candidates' => [$row['expiredCandidates'], IQueryBuilder::PARAM_STR],
            'held_candidates' => [$row['heldCandidates'], IQueryBuilder::PARAM_STR],
            'violations' => [$row['violations'], IQueryBuilder::PARAM_STR],
            'evaluated_at' => [$row['evaluatedAt'], IQueryBuilder::PARAM_DATETIME_IMMUTABLE],
            'validated_by' => [$row['validatedBy'], IQueryBuilder::PARAM_STR],
            'created_at' => [$row['createdAt'], IQueryBuilder::PARAM_DATETIME_IMMUTABLE],
        ];
    }

    private function mapRow(array $row): array {
        return [
            'revision' => (int)$row['revision'],
            'result' => (string)$row['result'],
            'checks' => (string)$row['checks'],
            'blockers' => (string)$row['blockers'],
            'activationRevision' => (int)$row['activation_revision'],
            'expiredCandidates' => (string)$row['expired_candidates'],
            'heldCandidates' => (string)$row['held_candidates'],
            'violations' => (string)$row['violations'],
            'evaluatedAt' => $this->date($row['evaluated_at']),
            'validatedBy' => (string)$row['validated_by'],
            'createdAt' => $this->date($row['created_at']),
        ];
    }

    private function date(mixed $value): DateTimeImmutable {
        return $value instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($value)
            : new DateTimeImmutable((string)$value, new DateTimeZone('UTC'));
    }
}
