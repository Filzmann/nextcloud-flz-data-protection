<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Privacy;

use DateInterval;
use DateTimeImmutable;
use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Db\RetentionExecutionActivationRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionExecutionProfileRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionCandidate;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPage;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPolicy;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProviderDescriptor;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionResult;
use OCP\IDBConnection;
use Throwable;

/**
 * V2-Löschpfad für die app-eigenen Revisionshistorien (DP-09): abgelöste
 * technische Aktivierungsrevisionen und Kundenprofil-Revisionen werden 24
 * Monate nach ihrer Supersession (created_at der Nachfolgerevision) gelöscht.
 * Die aktive neueste Revision ist nie Kandidat; Holds blockieren; Tokens binden
 * Kandidaten an Policy, Referenz und Supersessionszeitpunkt.
 */
final class RetentionRevisionHistoryExecutionProvider implements RetentionExecutionProvider
{
    public const ACTIVATION_POLICY_ID = 'retention_execution_activation_revision_delete';
    public const PROFILE_POLICY_ID = 'retention_execution_profile_revision_delete';
    private const DURATION = 'P24M';
    private const VERSION = '2.0';
    private const ACTIVATION_PREFIX = 'activation-revision:';
    private const PROFILE_PREFIX = 'profile-revision:';

    public function __construct(
        private RetentionExecutionActivationRepositoryInterface $activation,
        private RetentionExecutionProfileRepositoryInterface $profile,
        private RetentionHoldRepositoryInterface $holds,
        private IDBConnection $db,
    ) {
    }

    public function descriptor(): RetentionExecutionProviderDescriptor
    {
        return new RetentionExecutionProviderDescriptor(Application::APP_ID, 'Datenschutz-Center', self::VERSION, 100);
    }

    public function policies(): array
    {
        return [
            new RetentionExecutionPolicy(self::ACTIVATION_POLICY_ID, 'Technische Aktivierungsrevisionen', 'Audit-Nachweis der technischen Retention-V2-Aktivierung', 'COMPLETED_AT', self::DURATION, 'DELETE', self::VERSION),
            new RetentionExecutionPolicy(self::PROFILE_POLICY_ID, 'Kundenprofil-Revisionen', 'Audit-Nachweis der konfigurierten Rechts- und Backup-Profile', 'COMPLETED_AT', self::DURATION, 'DELETE', self::VERSION),
        ];
    }

    public function plan(RetentionExecutionRequest $request): RetentionExecutionPage
    {
        $this->assertRequest($request);
        [$repository, $prefix] = $this->scope($request->policyId());
        $cutoff = (new DateTimeImmutable($request->evaluatedAt()))->sub(new DateInterval(self::DURATION));
        $rows = $repository->supersededBefore($cutoff, $request->limit() * 2, 0);
        $candidates = [];
        $held = [];
        foreach ($rows as $row) {
            $reference = $prefix . $row['revision'];
            $supersededAt = $row['supersededAt'];
            if ($this->holds->activeFor($request->policyId(), $reference) !== null) {
                $held[] = $reference;
                continue;
            }
            $candidates[] = new RetentionExecutionCandidate(
                $request->policyId(),
                $reference,
                $supersededAt->format(DATE_ATOM),
                'DELETE',
                self::VERSION,
                $this->token($request->policyId(), $reference, $supersededAt),
            );
            if (count($candidates) >= $request->limit()) {
                break;
            }
        }
        return new RetentionExecutionPage($candidates, $held);
    }

    public function execute(RetentionExecutionBatch $batch): RetentionExecutionResult
    {
        $request = $batch->request();
        $this->assertRequest($request);
        [$repository, $prefix] = $this->scope($request->policyId());
        $deleted = [];
        $held = [];
        $stale = [];
        $failed = [];
        foreach ($batch->candidates() as $candidate) {
            $reference = $candidate->reference();
            $this->db->beginTransaction();
            try {
                $status = $this->executeCandidate($repository, $prefix, $request, $candidate);
                $this->db->commit();
                ${$status}[] = $reference;
            } catch (Throwable) {
                $this->db->rollBack();
                $failed[] = $reference;
            }
        }
        return new RetentionExecutionResult($deleted, $held, $stale, $failed);
    }

    private function executeCandidate(
        RetentionExecutionActivationRepositoryInterface|RetentionExecutionProfileRepositoryInterface $repository,
        string $prefix,
        RetentionExecutionRequest $request,
        RetentionExecutionCandidate $candidate,
    ): string {
        $reference = $candidate->reference();
        if (!str_starts_with($reference, $prefix) || !preg_match('/^[1-9][0-9]*$/', substr($reference, strlen($prefix)))) {
            return 'stale';
        }
        $revision = (int)substr($reference, strlen($prefix));
        $row = $repository->findRevisionForUpdate($revision);
        if ($row === null) {
            return 'stale';
        }
        $maxRevision = (int)($repository->latest()['revision'] ?? 0);
        $supersededAt = $repository->supersededAtOf($revision);
        if ($revision >= $maxRevision || $supersededAt === null) {
            return 'stale';
        }
        if ($supersededAt->add(new DateInterval(self::DURATION)) > new DateTimeImmutable($request->evaluatedAt())) {
            return 'stale';
        }
        if (!hash_equals($candidate->executionToken(), $this->token($request->policyId(), $reference, $supersededAt))) {
            return 'stale';
        }
        if ($this->holds->activeFor($request->policyId(), $reference) !== null) {
            return 'held';
        }
        return $repository->deleteIfSuperseded($revision, $maxRevision) ? 'deleted' : 'stale';
    }

    private function assertRequest(RetentionExecutionRequest $request): void
    {
        if (!in_array($request->policyId(), [self::ACTIVATION_POLICY_ID, self::PROFILE_POLICY_ID], true)
            || $request->policyVersion() !== self::VERSION) {
            throw new \DomainException('Die Retention-Richtlinienversion ist nicht verfügbar.');
        }
    }

    /**
     * @return array{0: RetentionExecutionActivationRepositoryInterface|RetentionExecutionProfileRepositoryInterface, 1: string}
     */
    private function scope(string $policyId): array
    {
        if ($policyId === self::ACTIVATION_POLICY_ID) {
            return [$this->activation, self::ACTIVATION_PREFIX];
        }
        return [$this->profile, self::PROFILE_PREFIX];
    }

    private function token(string $policyId, string $reference, DateTimeImmutable $supersededAt): string
    {
        return hash('sha256', $policyId . '|' . $reference . '|' . $supersededAt->format(DATE_ATOM) . '|' . self::VERSION);
    }
}
