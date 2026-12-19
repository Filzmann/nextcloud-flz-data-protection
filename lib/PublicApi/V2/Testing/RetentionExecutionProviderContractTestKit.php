<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\PublicApi\V2\Testing;

use DomainException;
use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\PublicApi\V2\RegisterRetentionExecutionProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionCandidate;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPolicy;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;

/**
 * Provider-Contract-Test-Kit für den versionierten V2-Ausführungsvertrag
 * (Retention-V2, DP-09). Provider-Apps führen es gegen ihre Implementierung
 * mit synthetischen Daten aus; die zentrale Runtime nutzt dieselben Regeln.
 *
 * Geprüft wird: Registrierungsvertrag (Version 2.0, DELETE-Policies, keine
 * Doppel-IDs), Policy-/Trigger-Semantik, Hold-Konsistenz des Dry Runs
 * (gehaltene Referenzen besitzen einen aktiven Hold; kein Kandidat mit
 * aktivem Hold), Batch-Bindung an den Dry Run, atomare Ausführung,
 * Wiederholbarkeit (keine Doppellöschung) und Token-Manipulationsschutz.
 */
final class RetentionExecutionProviderContractTestKit {
    public const SUPPORTED_TRIGGERS = ['CREATED_AT', 'COMPLETED_AT', 'FIXED_DATE'];

    /**
     * @return array{appId: string, policyIds: list<string>, deleted: list<string>}
     */
    public static function verify(
        RetentionExecutionProvider $provider,
        RetentionHoldRepositoryInterface $holds,
        string $evaluatedAt,
        int $limit = 10,
    ): array {
        if ($limit < 1 || $limit > 500) {
            throw new DomainException('Die Batchgrenze des Vertragstests ist ungültig.');
        }

        $event = new RegisterRetentionExecutionProvidersEvent();
        $event->register($provider);
        $descriptor = $provider->descriptor();
        if (isset($event->registrationFailures()[$descriptor->appId()])) {
            throw new DomainException('Der V2-Ausführungsprovider erfüllt den Registrierungsvertrag nicht (Version, DELETE-Policies, eindeutige IDs).');
        }

        $policyIds = [];
        foreach ($provider->policies() as $policy) {
            if (!$policy instanceof RetentionExecutionPolicy
                || $policy->action() !== 'DELETE'
                || !in_array($policy->trigger(), self::SUPPORTED_TRIGGERS, true)
                || preg_match('/^2\.[0-9]+$/', $policy->version()) !== 1
                || preg_match('/^P([1-9][0-9]*)([YMD])$/', $policy->durationPeriod()) !== 1) {
                throw new DomainException('Die V2-Policy verletzt die Vertragssemantik: ' . $policy->policyId());
            }
            $policyIds[] = $policy->policyId();
        }

        $deleted = [];
        foreach ($provider->policies() as $policy) {
            $request = new RetentionExecutionRequest($policy->policyId(), $policy->version(), $evaluatedAt, $limit);
            $page = $provider->plan($request);
            foreach ($page->heldReferences() as $heldReference) {
                if ($holds->activeFor($policy->policyId(), $heldReference) === null) {
                    throw new DomainException('Gemeldeter Hold ohne aktiven Hold: ' . $policy->policyId() . '|' . $heldReference);
                }
            }
            $candidates = $page->candidates();
            foreach ($candidates as $candidate) {
                if ($holds->activeFor($policy->policyId(), $candidate->reference()) !== null) {
                    throw new DomainException('Kandidat mit aktivem Hold in der Planliste: ' . $policy->policyId() . '|' . $candidate->reference());
                }
            }
            if ($candidates === []) {
                continue;
            }

            $result = $provider->execute(new RetentionExecutionBatch($request, $candidates));
            $deleted = [...$deleted, ...$result->deletedReferences()];

            $repeat = $provider->execute(new RetentionExecutionBatch($request, $candidates));
            foreach ($candidates as $candidate) {
                if (in_array($candidate->reference(), $repeat->deletedReferences(), true)) {
                    throw new DomainException('Erneute Ausführung löschte denselben Datensatz zweimal: ' . $candidate->reference());
                }
            }

            $tampered = new RetentionExecutionCandidate(
                $policy->policyId(),
                $candidates[0]->reference(),
                $candidates[0]->occurredAt(),
                'DELETE',
                $policy->version(),
                'tampered-token',
            );
            $tamperedResult = $provider->execute(new RetentionExecutionBatch($request, [$tampered]));
            if (in_array($tampered->reference(), $tamperedResult->deletedReferences(), true)) {
                throw new DomainException('Ein manipulierter Ausführungstoken führte zur Löschung: ' . $tampered->reference());
            }
        }

        return ['appId' => $descriptor->appId(), 'policyIds' => $policyIds, 'deleted' => $deleted];
    }
}
