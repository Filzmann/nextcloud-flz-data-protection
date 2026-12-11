<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Db;

use DateTimeImmutable;

interface RetentionExecutionProfileRepositoryInterface {
    public function latest(): ?array;

    /** @return list<array<string, mixed>> */
    public function history(): array;

    /** @return list<array<string, mixed>> */
    public function historyForUid(string $uid, int $limit, int $offset, \DateTimeImmutable $asOf): array;

    /** @param array<string, mixed> $configuration */
    public function append(array $configuration): array;

    /**
     * Abgelöste Revisionen, deren Supersession (created_at der Nachfolgerevision)
     * höchstens $cutoff ist. Jede Zeile enthält zusätzlich 'supersededAt'.
     *
     * @return list<array<string, mixed>>
     */
    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array;

    /**
     * Zeitpunkt der Supersession einer Revision; null für die aktive neueste Revision
     * oder eine unbekannte Revision.
     */
    public function supersededAtOf(int $revision): ?DateTimeImmutable;

    /** @return array<string, mixed>|null */
    public function findRevisionForUpdate(int $revision): ?array;

    /**
     * Löscht eine Revision nur, wenn sie nicht die aktive neueste ist
     * ($revision < $maxRevision); gibt zurück, ob eine Zeile gelöscht wurde.
     */
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool;
}
