<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Db;

/**
 * Append-only Nachweis der Post-Restore-Revalidierung (DP-09): jeder Lauf
 * wird revisionsgesichert angehängt; bestehende Einträge werden nie geändert
 * oder gelöscht.
 */
interface RetentionRestoreRevalidationRepositoryInterface {
    /** @return array<string, mixed>|null */
    public function latest(): ?array;

    /** @return list<array<string, mixed>> */
    public function history(): array;

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     * @throws \DomainException bei konkurrierender Änderung der Revision
     */
    public function appendIfCurrent(array $record, int $expectedRevision): array;
}
