<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Db\RetentionExecutionActivationRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionExecutionProfileRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\Privacy\RetentionRevisionHistoryExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionCandidate;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;

/**
 * RED-Test für den DP-09-Löschpfad der app-eigenen Revisionshistorien:
 * abgelöste Aktivierungs- und Profilrevisionen werden P24M nach Supersession
 * gelöscht, aktive (neueste) Revisionen nie, Holds blockieren, Tokens schützen.
 */

$makeRows = static function (array $revisions): array {
    $rows = [];
    foreach ($revisions as $revision => $createdAt) {
        $rows[$revision] = [
            'revision' => $revision,
            'createdAt' => new DateTimeImmutable($createdAt),
        ];
    }
    return $rows;
};

$activationRows = $makeRows([
    1 => '2024-01-01T00:00:00+00:00',
    2 => '2024-06-01T00:00:00+00:00',
    3 => '2026-01-01T00:00:00+00:00',
]);
$profileRows = $makeRows([
    1 => '2024-02-01T00:00:00+00:00',
    2 => '2026-02-01T00:00:00+00:00',
]);

$activationRepo = new class($activationRows) implements RetentionExecutionActivationRepositoryInterface {
    public function __construct(public array $rows) {}
    public function latest(): ?array
    {
        $max = $this->rows === [] ? null : $this->rows[max(array_keys($this->rows))];
        return $max;
    }
    public function history(): array
    {
        ksort($this->rows);
        return array_values($this->rows);
    }
    public function historyForUid(string $uid, int $limit, int $offset, DateTimeImmutable $asOf): array { return []; }
    public function appendIfCurrent(array $configuration, int $expectedRevision): array { return $configuration; }
    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array
    {
        $rows = $this->history();
        $out = [];
        $count = count($rows);
        for ($i = 0; $i < $count - 1; $i++) {
            $supersededAt = $rows[$i + 1]['createdAt'];
            if ($supersededAt <= $cutoff) {
                $row = $rows[$i];
                $row['supersededAt'] = $supersededAt;
                $out[] = $row;
            }
        }
        return array_slice($out, $offset, $limit);
    }
    public function supersededAtOf(int $revision): ?DateTimeImmutable
    {
        $rows = $this->history();
        foreach ($rows as $i => $row) {
            if ((int)$row['revision'] === $revision) {
                return $i + 1 < count($rows) ? $rows[$i + 1]['createdAt'] : null;
            }
        }
        return null;
    }
    public function findRevisionForUpdate(int $revision): ?array
    {
        return $this->rows[$revision] ?? null;
    }
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool
    {
        if (!isset($this->rows[$revision]) || $revision >= $maxRevision) {
            return false;
        }
        unset($this->rows[$revision]);
        return true;
    }
};

$profileRepo = new class($profileRows) implements RetentionExecutionProfileRepositoryInterface {
    public function __construct(public array $rows) {}
    public function latest(): ?array
    {
        $max = $this->rows === [] ? null : $this->rows[max(array_keys($this->rows))];
        return $max;
    }
    public function history(): array
    {
        ksort($this->rows);
        return array_values($this->rows);
    }
    public function historyForUid(string $uid, int $limit, int $offset, DateTimeImmutable $asOf): array { return []; }
    public function append(array $configuration): array { return $configuration; }
    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array
    {
        $rows = $this->history();
        $out = [];
        $count = count($rows);
        for ($i = 0; $i < $count - 1; $i++) {
            $supersededAt = $rows[$i + 1]['createdAt'];
            if ($supersededAt <= $cutoff) {
                $row = $rows[$i];
                $row['supersededAt'] = $supersededAt;
                $out[] = $row;
            }
        }
        return array_slice($out, $offset, $limit);
    }
    public function supersededAtOf(int $revision): ?DateTimeImmutable
    {
        $rows = $this->history();
        foreach ($rows as $i => $row) {
            if ((int)$row['revision'] === $revision) {
                return $i + 1 < count($rows) ? $rows[$i + 1]['createdAt'] : null;
            }
        }
        return null;
    }
    public function findRevisionForUpdate(int $revision): ?array
    {
        return $this->rows[$revision] ?? null;
    }
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool
    {
        if (!isset($this->rows[$revision]) || $revision >= $maxRevision) {
            return false;
        }
        unset($this->rows[$revision]);
        return true;
    }
};

$holds = new class implements RetentionHoldRepositoryInterface {
    public array $held = [];
    public function activeFor(string $policyId, string $recordReference): ?array
    {
        return isset($this->held[$policyId . ':' . $recordReference]) ? ['id' => 1] : null;
    }
    public function place(string $policyId, string $recordReference, string $reasonCode, string $evidenceReference, string $placedBy, DateTimeImmutable $placedAt, DateTimeImmutable $reviewDueAt): int { return 1; }
    public function releaseActive(string $policyId, string $recordReference, string $releasedBy, DateTimeImmutable $releasedAt): bool { return true; }
};

$db = new class implements OCP\IDBConnection {
    public function beginTransaction(): void {}
    public function commit(): void {}
    public function rollBack(): void {}
};

$provider = new RetentionRevisionHistoryExecutionProvider($activationRepo, $profileRepo, $holds, $db);

$policies = [];
foreach ($provider->policies() as $policy) {
    $policies[$policy->policyId()] = $policy;
}
$activationPolicyId = RetentionRevisionHistoryExecutionProvider::ACTIVATION_POLICY_ID;
$profilePolicyId = RetentionRevisionHistoryExecutionProvider::PROFILE_POLICY_ID;
if (!isset($policies[$activationPolicyId], $policies[$profilePolicyId])) {
    throw new RuntimeException('Der Provider meldet nicht beide Revisions-Policies.');
}
if ($policies[$activationPolicyId]->durationPeriod() !== 'P24M' || $policies[$activationPolicyId]->action() !== 'DELETE') {
    throw new RuntimeException('Die Aktivierungs-Policy muss P24M/DELETE sein.');
}

$evaluatedAt = '2026-09-01T10:00:00+00:00';

// Plan: nur Rev 1 (Supersession 2024-06-01 <= Cutoff 2024-09-01) ist fällig;
// Rev 2 (Supersession 2026-01-01) nicht, aktive Rev 3 nie.
$request = new RetentionExecutionRequest($activationPolicyId, '2.0', $evaluatedAt, 100);
$plan = $provider->plan($request);
$refs = array_map(static fn($c) => $c->reference(), $plan->candidates());
if ($refs !== ['activation-revision:1']) {
    throw new RuntimeException('Plan enthält nicht genau die fällige abgelöste Revision: ' . json_encode($refs));
}

// Execute: Rev 1 wird gelöscht.
$result = $provider->execute(new RetentionExecutionBatch($request, $plan->candidates()));
if ($result->deletedReferences() !== ['activation-revision:1'] || isset($activationRepo->rows[1])) {
    throw new RuntimeException('Fällige abgelöste Aktivierungsrevision wird nicht gelöscht.');
}
if (isset($activationRepo->rows[3]) === false) {
    throw new RuntimeException('Aktive neueste Revision darf niemals gelöscht werden.');
}

// Hold blockiert: Plan meldet held, Execute löscht nicht.
$holds->held[$activationPolicyId . ':activation-revision:2'] = true;
$request2 = new RetentionExecutionRequest($activationPolicyId, '2.0', '2028-09-01T10:00:00+00:00', 100);
$plan2 = $provider->plan($request2);
$refs2 = array_map(static fn($c) => $c->reference(), $plan2->candidates());
if ($refs2 !== [] || $plan2->heldReferences() !== ['activation-revision:2']) {
    throw new RuntimeException('Hold wird im Plan nicht als held geführt.');
}
$result2 = $provider->execute(new RetentionExecutionBatch($request2, $plan2->candidates()));
if (!isset($activationRepo->rows[2]) || $result2->deletedReferences() !== []) {
    throw new RuntimeException('Per Hold gesperrte Revision darf nicht gelöscht werden.');
}
unset($holds->held[$activationPolicyId . ':activation-revision:2']);

// Token-Manipulation: stale, keine Löschung.
$tampered = new RetentionExecutionCandidate(
    $activationPolicyId,
    'activation-revision:2',
    '2026-01-01T00:00:00+00:00',
    'DELETE',
    '2.0',
    str_repeat('0', 64),
);
$request3 = new RetentionExecutionRequest($activationPolicyId, '2.0', '2028-09-01T10:00:00+00:00', 100);
$result3 = $provider->execute(new RetentionExecutionBatch($request3, [$tampered]));
if ($result3->staleReferences() !== ['activation-revision:2'] || !isset($activationRepo->rows[2])) {
    throw new RuntimeException('Manipulierter Token muss stale liefern und die Zeile erhalten.');
}

// Aktive neueste Revision ist auch nach Jahrzehnten kein Kandidat.
$request4 = new RetentionExecutionRequest($activationPolicyId, '2.0', '2040-01-01T00:00:00+00:00', 100);
$plan4 = $provider->plan($request4);
$refs4 = array_map(static fn($c) => $c->reference(), $plan4->candidates());
if (in_array('activation-revision:3', $refs4, true)) {
    throw new RuntimeException('Die aktive neueste Revision darf nie zur Löschung geplant werden.');
}

// Profil-Policy: Rev 1 (Supersession 2026-02-01, fällig ab 2028-02-01) wird gelöscht.
$requestP = new RetentionExecutionRequest($profilePolicyId, '2.0', '2028-09-01T10:00:00+00:00', 100);
$planP = $provider->plan($requestP);
$refsP = array_map(static fn($c) => $c->reference(), $planP->candidates());
if ($refsP !== ['profile-revision:1']) {
    throw new RuntimeException('Profil-Plan enthält nicht genau die fällige Revision: ' . json_encode($refsP));
}
$resultP = $provider->execute(new RetentionExecutionBatch($requestP, $planP->candidates()));
if ($resultP->deletedReferences() !== ['profile-revision:1'] || isset($profileRepo->rows[1])) {
    throw new RuntimeException('Fällige Profilrevision wird nicht gelöscht.');
}

// Unbekannte Policy wird abgelehnt.
try {
    $provider->plan(new RetentionExecutionRequest('unknown_policy', '2.0', $evaluatedAt, 100));
    throw new RuntimeException('Unbekannte Policy wurde nicht abgelehnt.');
} catch (DomainException) {
    // erwartet
}

// Provider-Contract-Kit (V2) gegen den echten Provider mit frischen synthetischen Daten:
// Registrierungsvertrag, Hold-Konsistenz, Batch-Bindung, atomares Löschen,
// Wiederholbarkeit (stale statt Doppellöschung) und Token-Manipulationsschutz.
$kitActivationRepo = new class($makeRows([1 => '2024-01-01T00:00:00+00:00', 2 => '2024-06-01T00:00:00+00:00', 3 => '2026-01-01T00:00:00+00:00'])) implements RetentionExecutionActivationRepositoryInterface {
    public function __construct(public array $rows) {}
    public function latest(): ?array { return $this->rows === [] ? null : $this->rows[max(array_keys($this->rows))]; }
    public function history(): array { ksort($this->rows); return array_values($this->rows); }
    public function historyForUid(string $uid, int $limit, int $offset, DateTimeImmutable $asOf): array { return []; }
    public function appendIfCurrent(array $configuration, int $expectedRevision): array { return $configuration; }
    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array
    {
        $rows = $this->history();
        $out = [];
        $count = count($rows);
        for ($i = 0; $i < $count - 1; $i++) {
            if ($rows[$i + 1]['createdAt'] <= $cutoff) {
                $row = $rows[$i];
                $row['supersededAt'] = $rows[$i + 1]['createdAt'];
                $out[] = $row;
            }
        }
        return array_slice($out, $offset, $limit);
    }
    public function supersededAtOf(int $revision): ?DateTimeImmutable
    {
        $rows = $this->history();
        foreach ($rows as $i => $row) {
            if ((int)$row['revision'] === $revision) return $i + 1 < count($rows) ? $rows[$i + 1]['createdAt'] : null;
        }
        return null;
    }
    public function findRevisionForUpdate(int $revision): ?array { return $this->rows[$revision] ?? null; }
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool
    {
        if (!isset($this->rows[$revision]) || $revision >= $maxRevision) return false;
        unset($this->rows[$revision]);
        return true;
    }
};
$kitProfileRepo = new class($makeRows([1 => '2024-02-01T00:00:00+00:00', 2 => '2026-02-01T00:00:00+00:00'])) implements RetentionExecutionProfileRepositoryInterface {
    public function __construct(public array $rows) {}
    public function latest(): ?array { return $this->rows === [] ? null : $this->rows[max(array_keys($this->rows))]; }
    public function history(): array { ksort($this->rows); return array_values($this->rows); }
    public function historyForUid(string $uid, int $limit, int $offset, DateTimeImmutable $asOf): array { return []; }
    public function append(array $configuration): array { return $configuration; }
    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array
    {
        $rows = $this->history();
        $out = [];
        $count = count($rows);
        for ($i = 0; $i < $count - 1; $i++) {
            if ($rows[$i + 1]['createdAt'] <= $cutoff) {
                $row = $rows[$i];
                $row['supersededAt'] = $rows[$i + 1]['createdAt'];
                $out[] = $row;
            }
        }
        return array_slice($out, $offset, $limit);
    }
    public function supersededAtOf(int $revision): ?DateTimeImmutable
    {
        $rows = $this->history();
        foreach ($rows as $i => $row) {
            if ((int)$row['revision'] === $revision) return $i + 1 < count($rows) ? $rows[$i + 1]['createdAt'] : null;
        }
        return null;
    }
    public function findRevisionForUpdate(int $revision): ?array { return $this->rows[$revision] ?? null; }
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool
    {
        if (!isset($this->rows[$revision]) || $revision >= $maxRevision) return false;
        unset($this->rows[$revision]);
        return true;
    }
};
$kitHolds = new class implements RetentionHoldRepositoryInterface {
    public array $held = [];
    public function activeFor(string $policyId, string $recordReference): ?array
    {
        return isset($this->held[$policyId . ':' . $recordReference]) ? ['id' => 1] : null;
    }
    public function place(string $policyId, string $recordReference, string $reasonCode, string $evidenceReference, string $placedBy, DateTimeImmutable $placedAt, DateTimeImmutable $reviewDueAt): int { return 1; }
    public function releaseActive(string $policyId, string $recordReference, string $releasedBy, DateTimeImmutable $releasedAt): bool { return true; }
};
$kitProvider = new RetentionRevisionHistoryExecutionProvider($kitActivationRepo, $kitProfileRepo, $kitHolds, $db);
$kitResult = \OCA\FlzDataProtection\PublicApi\V2\Testing\RetentionExecutionProviderContractTestKit::verify($kitProvider, $kitHolds, '2028-09-01T10:00:00+00:00');
if ($kitResult['appId'] !== 'flz_data_protection'
    || $kitResult['policyIds'] !== [RetentionRevisionHistoryExecutionProvider::ACTIVATION_POLICY_ID, RetentionRevisionHistoryExecutionProvider::PROFILE_POLICY_ID]
    || $kitResult['deleted'] !== ['activation-revision:1', 'activation-revision:2', 'profile-revision:1']) {
    throw new RuntimeException('Der echte V2-Provider besteht das Contract-Kit nicht: ' . json_encode($kitResult));
}
if (isset($kitActivationRepo->rows[3]) === false || isset($kitProfileRepo->rows[2]) === false) {
    throw new RuntimeException('Das Contract-Kit darf aktive neueste Revisionen niemals löschen.');
}

echo "Data Protection revision-history execution provider tests passed.\n";
