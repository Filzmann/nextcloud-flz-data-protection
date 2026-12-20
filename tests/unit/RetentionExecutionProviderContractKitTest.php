<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionCandidate;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPage;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPolicy;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProviderDescriptor;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionResult;
use OCA\FlzDataProtection\PublicApi\V2\Testing\RetentionExecutionProviderContractTestKit;

$makeHolds = static function (): RetentionHoldRepositoryInterface {
    return new class implements RetentionHoldRepositoryInterface {
        /** @var array<string, array<string, mixed>> */
        public array $held = [];
        public function activeFor(string $policyId, string $recordReference): ?array
        {
            return $this->held[$policyId . '|' . $recordReference] ?? null;
        }
        public function place(string $policyId, string $recordReference, string $reasonCode, string $evidenceReference, string $placedBy, DateTimeImmutable $placedAt, DateTimeImmutable $reviewDueAt): int
        {
            $this->held[$policyId . '|' . $recordReference] = ['id' => count($this->held) + 1];
            return count($this->held);
        }
        public function releaseActive(string $policyId, string $recordReference, string $releasedBy, DateTimeImmutable $releasedAt): bool
        {
            unset($this->held[$policyId . '|' . $recordReference]);
            return true;
        }
    };
};

/** Synthetischer, vertragskonformer In-Memory-Provider. */
$makeProvider = static function (array $store, array $pageHeld = [], bool $doubleDelete = false, string $action = 'DELETE'): RetentionExecutionProvider {
    return new class($store, $pageHeld, $doubleDelete, $action) implements RetentionExecutionProvider {
        public function __construct(
            public array $store,
            private array $pageHeld,
            private bool $doubleDelete,
            private string $action,
        ) {}
        public function descriptor(): RetentionExecutionProviderDescriptor { return new RetentionExecutionProviderDescriptor('synthetic_app', 'Synthetischer Testprovider', '2.0', 100); }
        public function policies(): array { return [new RetentionExecutionPolicy('synthetic_delete', 'Synthetische Daten', 'Vertragstest', 'COMPLETED_AT', 'P1Y', $this->action, '2.0')]; }
        public function plan(RetentionExecutionRequest $request): RetentionExecutionPage
        {
            $candidates = [];
            foreach (array_keys($this->store) as $ref) {
                $candidates[] = new RetentionExecutionCandidate($request->policyId(), $ref, '2025-01-01T00:00:00+00:00', 'DELETE', $request->policyVersion(), 'token-' . $ref);
            }
            return new RetentionExecutionPage($candidates, $this->pageHeld);
        }
        public function execute(RetentionExecutionBatch $batch): RetentionExecutionResult
        {
            $deleted = [];
            $stale = [];
            foreach ($batch->candidates() as $candidate) {
                $ref = $candidate->reference();
                if (!isset($this->store[$ref]) || $candidate->executionToken() !== 'token-' . $ref) {
                    $stale[] = $ref;
                    continue;
                }
                unset($this->store[$ref]);
                $deleted[] = $ref;
                if ($this->doubleDelete) {
                    $this->store[$ref] = true; // Provider-Bug: Datensatz bleibt "löschbar"
                }
            }
            return new RetentionExecutionResult($deleted, [], $stale, []);
        }
    };
};

// 1. Vertragskonformer Provider besteht das Kit; gelöschte Referenzen werden gemeldet.
$holds = $makeHolds();
$provider = $makeProvider(['synthetic:1' => true, 'synthetic:2' => true]);
$verified = RetentionExecutionProviderContractTestKit::verify($provider, $holds, '2026-06-01T00:00:00+00:00');
if ($verified['appId'] !== 'synthetic_app'
    || $verified['policyIds'] !== ['synthetic_delete']
    || $verified['deleted'] !== ['synthetic:1', 'synthetic:2']) {
    throw new RuntimeException('Das Kit meldet denProvider-Vertrag nicht korrekt: ' . json_encode($verified));
}
if ($provider->store !== []) {
    throw new RuntimeException('Das Kit muss den Batch tatsächlich ausführen.');
}

// 2. Kandidat mit aktivem Hold in der Planliste verletzt den Vertrag.
$holds = $makeHolds();
$holds->held['synthetic_delete|synthetic:1'] = ['id' => 1];
$provider = $makeProvider(['synthetic:1' => true]);
try {
    RetentionExecutionProviderContractTestKit::verify($provider, $holds, '2026-06-01T00:00:00+00:00');
    throw new RuntimeException('Ein Kandidat mit aktivem Hold wurde vom Kit akzeptiert.');
} catch (DomainException) {
}

// 3. Gemeldeter Hold ohne aktiven Hold verletzt den Vertrag.
$holds = $makeHolds();
$provider = $makeProvider(['synthetic:1' => true], ['synthetic:ghost']);
try {
    RetentionExecutionProviderContractTestKit::verify($provider, $holds, '2026-06-01T00:00:00+00:00');
    throw new RuntimeException('Ein nicht aktiver Hold wurde vom Kit akzeptiert.');
} catch (DomainException) {
}

// 4. Nicht-DELETE-Policy wird über den Registrierungsvertrag abgelehnt.
$holds = $makeHolds();
$provider = $makeProvider([], [], false, 'REVIEW');
try {
    RetentionExecutionProviderContractTestKit::verify($provider, $holds, '2026-06-01T00:00:00+00:00');
    throw new RuntimeException('Eine REVIEW-Policy wurde im V2-Ausführungsvertrag akzeptiert.');
} catch (DomainException) {
}

// 5. Doppellöschung (nicht wiederholbarer Lauf) verletzt den Vertrag.
$holds = $makeHolds();
$provider = $makeProvider(['synthetic:1' => true], [], true);
try {
    RetentionExecutionProviderContractTestKit::verify($provider, $holds, '2026-06-01T00:00:00+00:00');
    throw new RuntimeException('Eine doppelte Löschung wurde vom Kit nicht erkannt.');
} catch (DomainException) {
}

// 6. Gehaltener Datensatz wird geplant als held, bleibt aber im Bestand.
$holds = $makeHolds();
$holds->held['synthetic_delete|synthetic:9'] = ['id' => 5];
$provider = new class implements RetentionExecutionProvider {
    public function descriptor(): RetentionExecutionProviderDescriptor { return new RetentionExecutionProviderDescriptor('synthetic_app', 'Synthetischer Testprovider', '2.0', 100); }
    public function policies(): array { return [new RetentionExecutionPolicy('synthetic_delete', 'Synthetische Daten', 'Vertragstest', 'COMPLETED_AT', 'P1Y', 'DELETE', '2.0')]; }
    public function plan(RetentionExecutionRequest $request): RetentionExecutionPage
    {
        return new RetentionExecutionPage([], ['synthetic:9']);
    }
    public function execute(RetentionExecutionBatch $batch): RetentionExecutionResult
    {
        throw new RuntimeException('execute() darf bei leerer Kandidatenliste nicht aufgerufen werden.');
    }
};
$verified = RetentionExecutionProviderContractTestKit::verify($provider, $holds, '2026-06-01T00:00:00+00:00');
if ($verified['deleted'] !== []) {
    throw new RuntimeException('Ein rein gehaltener Lauf darf keine Löschung melden.');
}

echo "Retention execution V2 provider contract kit tests passed.\n";
