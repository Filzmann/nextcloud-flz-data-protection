<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Service;

use DateInterval;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionRestoreRevalidationRepositoryInterface;
use OCA\FlzDataProtection\PublicApi\V2\RegisterRetentionExecutionProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPolicy;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Post-Restore-Revalidierung (DP-09, Abschnitt „Retention und Lifecycle"):
 * Nach einem Restore werden Aktivierung, Policy, Providerkompatibilität,
 * Trigger und Holds erneut geprüft, bevor irgendein DELETE-Lauf wieder
 * freigegeben ist. Die Revalidierung ist ein reiner Dry Run — sie plant
 * abgelaufene (z. B. aus einem Backup wiederhergestellte) Datensätze erneut
 * als Löschkandidaten, reaktiviert aber niemals einen Datensatz dauerhaft.
 *
 * Jeder Lauf wird revisionsgesichert und append-only persistiert. Die
 * Ausführung selbst bleibt fail-closed: nur native Nextcloud-Admins dürfen
 * die Revalidierung auslösen (deny by default); die fachliche Prüfung bleibt
 * der Gruppe „Datenschutzbeauftragte" vorbehalten.
 */
final class RetentionRestoreRevalidationService {
    /** Für V2-DELETE-Policies unterstützte Trigger (Vertrag privacy-architecture.md). */
    private const SUPPORTED_TRIGGERS = ['CREATED_AT', 'COMPLETED_AT', 'FIXED_DATE'];
    private const SUPPORTED_ACTION = 'DELETE';

    public function __construct(
        private RetentionExecutionProfileStatus $activation,
        private IEventDispatcher $events,
        private RetentionHoldRepositoryInterface $holds,
        private RetentionRestoreRevalidationRepositoryInterface $repository,
        private IGroupManager $groups,
        private IUserSession $session,
        private ITimeFactory $clock,
        private LoggerInterface $logger,
    ) {}

    /** Nur native Nextcloud-Admins; DPO-Gruppenmitgliedschaft allein genügt nicht. */
    public function canRevalidate(): bool {
        $uid = $this->session->getUser()?->getUID() ?? '';
        if ($uid === '') return false;
        try {
            return $this->groups->isAdmin($uid);
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{latest: array<string, mixed>|null, history: list<array<string, mixed>>} */
    public function status(): array {
        return [
            'latest' => $this->serialize($this->repository->latest()),
            'history' => array_map(fn(array $row): array => $this->serialize($row), $this->repository->history()),
        ];
    }

    /**
     * Prüft nach einem Restore alle technischen Gates erneut und persistiert
     * den Nachweis revisionsgesichert. Liefert niemals eine Reaktivierung von
     * Daten: `reactivatedReferences` ist immer leer.
     *
     * @return array{result: string, gates: array<string, bool>, blockers: list<string>, expiredCandidates: list<string>, heldCandidates: list<string>, violations: list<string>, reactivatedReferences: list<string>, revision: int, validatedBy: string, validatedAt: string, evaluatedAt: string}
     */
    public function revalidate(?string $asOf = null): array {
        $uid = $this->session->getUser()?->getUID() ?? '';
        if ($uid === '' || !$this->canRevalidate()) {
            throw new DomainException('Zugriff verweigert.');
        }
        $now = $this->clock->now();
        try {
            $at = (new DateTimeImmutable($asOf ?? 'now'))->format(DATE_ATOM);
        } catch (Throwable $error) {
            throw new InvalidArgumentException('Ungültiger Bewertungszeitpunkt.', 0, $error);
        }

        $gates = [
            'activation' => false,
            'policy' => false,
            'providerCompatibility' => false,
            'trigger' => false,
            'holds' => false,
            'expiry' => false,
        ];
        $blockers = [];
        $expiredCandidates = [];
        $heldCandidates = [];
        $violations = [];

        // Gate 1 — Aktivierung (fail-closed; deckt Post-Restore-Blocker wie
        // technical_verification_due oder in die Zukunft datierte Prüfzeitpunkte ab).
        $status = $this->activation->status();
        $approved = $status['configuration']['approvedPolicyIds'] ?? [];
        if (!is_array($approved)) $approved = [];
        $gates['activation'] = ($status['executionAvailable'] ?? false) === true
            && ($status['blockers'] ?? []) === []
            && $approved !== [];
        if (!$gates['activation']) {
            $blockers[] = 'activation_not_available';
        }

        if ($gates['activation']) {
            // Gate 2+3 — Provider-Discovery und -Kompatibilität (versioniert, lazy registriert).
            $event = new RegisterRetentionExecutionProvidersEvent();
            try {
                $this->events->dispatchTyped($event);
            } catch (Throwable $error) {
                $this->logger->error('Provider-Discovery bei der Post-Restore-Revalidierung fehlgeschlagen.', [
                    'stage' => 'restore_revalidation',
                    'error_type' => get_debug_type($error),
                ]);
                $blockers[] = 'provider_discovery_failed';
                $event = null;
            }
            $covered = [];
            if ($event !== null) {
                foreach ($event->registrationFailures() as $failedAppId => $_failure) {
                    foreach ($approved as $approvedId) {
                        if (str_starts_with((string)$approvedId, $failedAppId . ':')) {
                            $blockers[] = 'provider_incompatible';
                        }
                    }
                }
                foreach ($event->providers() as $appId => $provider) {
                    try {
                        $descriptor = $provider->descriptor();
                        if ($descriptor->contractVersion() !== '2.0'
                            || $descriptor->maxBatchSize() < 1
                            || $descriptor->maxBatchSize() > 500) {
                            $blockers[] = 'provider_incompatible';
                            continue;
                        }
                        foreach ($provider->policies() as $policy) {
                            $covered[$appId . ':' . $policy->policyId()] = ['provider' => $provider, 'descriptor' => $descriptor, 'policy' => $policy];
                        }
                    } catch (Throwable $error) {
                        $this->logger->error('Provider-Prüfung bei der Post-Restore-Revalidierung fehlgeschlagen.', [
                            'stage' => 'restore_revalidation',
                            'provider_app_id' => $appId,
                            'error_type' => get_debug_type($error),
                        ]);
                        $blockers[] = 'provider_incompatible';
                    }
                }
            }

            // Gate 2 — Policy-Abdeckung: jede genehmigte Policy muss gedeckt sein.
            $missing = array_values(array_diff($approved, array_keys($covered)));
            $gates['policy'] = $missing === [] && $blockers === [];
            if ($missing !== []) {
                $blockers[] = 'policy_coverage_incomplete';
            }

            // Gate 3+4 — Providerkompatibilität und Trigger jeder gedeckten Policy erneut prüfen.
            $gates['providerCompatibility'] = $gates['policy'] && !in_array('provider_incompatible', $blockers, true);
            $gates['trigger'] = $gates['policy'];
            foreach ($covered as $approvedId => $entry) {
                if (!in_array($approvedId, $approved, true)) continue;
                $policy = $entry['policy'];
                if (!$policy instanceof RetentionExecutionPolicy
                    || $policy->action() !== self::SUPPORTED_ACTION
                    || preg_match('/^2\.[0-9]+$/', $policy->version()) !== 1
                    || !in_array($policy->trigger(), self::SUPPORTED_TRIGGERS, true)
                    || preg_match('/^P([1-9][0-9]*)([YMD])$/', $policy->durationPeriod()) !== 1) {
                    $gates['trigger'] = false;
                    $blockers[] = 'trigger_or_policy_invalid';
                }
            }

            // Gate 5+6 — Holds und Expiry per Dry Run (read-only, keine destruktive Aktion).
            if ($gates['policy']) {
                $gates['holds'] = true;
                $gates['expiry'] = true;
                foreach ($approved as $approvedId) {
                    if (!isset($covered[(string)$approvedId])) continue;
                    $entry = $covered[(string)$approvedId];
                    /** @var RetentionExecutionProvider $provider */
                    $provider = $entry['provider'];
                    $policy = $entry['policy'];
                    try {
                        $request = new RetentionExecutionRequest($policy->policyId(), $policy->version(), $at, min(100, $entry['descriptor']->maxBatchSize()));
                        $page = $provider->plan($request);
                    } catch (Throwable $error) {
                        $this->logger->error('Dry Run bei der Post-Restore-Revalidierung fehlgeschlagen.', [
                            'stage' => 'restore_revalidation',
                            'policy_id' => $policy->policyId(),
                            'error_type' => get_debug_type($error),
                        ]);
                        $gates['holds'] = false;
                        $gates['expiry'] = false;
                        $blockers[] = 'dry_run_failed';
                        continue;
                    }
                    foreach ($page->heldReferences() as $heldReference) {
                        $heldCandidates[] = $heldReference;
                        try {
                            if ($this->holds->activeFor($policy->policyId(), $heldReference) === null) {
                                $violations[] = $policy->policyId() . '|' . $heldReference;
                                $gates['holds'] = false;
                            }
                        } catch (Throwable $error) {
                            $this->logger->error('Hold-Prüfung bei der Post-Restore-Revalidierung fehlgeschlagen.', [
                                'stage' => 'restore_revalidation',
                                'policy_id' => $policy->policyId(),
                                'error_type' => get_debug_type($error),
                            ]);
                            $gates['holds'] = false;
                            $blockers[] = 'hold_gate_failed';
                        }
                    }
                    foreach ($page->candidates() as $candidate) {
                        try {
                            $hold = $this->holds->activeFor($policy->policyId(), $candidate->reference());
                        } catch (Throwable $error) {
                            $this->logger->error('Hold-Prüfung bei der Post-Restore-Revalidierung fehlgeschlagen.', [
                                'stage' => 'restore_revalidation',
                                'policy_id' => $policy->policyId(),
                                'error_type' => get_debug_type($error),
                            ]);
                            $gates['holds'] = false;
                            $blockers[] = 'hold_gate_failed';
                            continue;
                        }
                        if ($hold !== null) {
                            $violations[] = $policy->policyId() . '|' . $candidate->reference();
                            $gates['holds'] = false;
                            continue;
                        }
                        if (!$this->isExpired($candidate->occurredAt(), $policy->durationPeriod(), new DateTimeImmutable($at))) {
                            $violations[] = $policy->policyId() . '|' . $candidate->reference();
                            $gates['expiry'] = false;
                            continue;
                        }
                        $expiredCandidates[] = $candidate->reference();
                    }
                }
            }
        }

        $result = in_array(false, $gates, true) ? 'failed' : 'passed';
        $latest = $this->repository->latest();
        $record = $this->repository->appendIfCurrent([
            'result' => $result,
            'checks' => json_encode($gates, JSON_THROW_ON_ERROR),
            'blockers' => json_encode(array_values(array_unique($blockers)), JSON_THROW_ON_ERROR),
            'activationRevision' => (int)($status['configuration']['revision'] ?? 0),
            'expiredCandidates' => json_encode($expiredCandidates, JSON_THROW_ON_ERROR),
            'heldCandidates' => json_encode($heldCandidates, JSON_THROW_ON_ERROR),
            'violations' => json_encode($violations, JSON_THROW_ON_ERROR),
            'evaluatedAt' => new DateTimeImmutable($at),
            'validatedBy' => $uid,
            'createdAt' => $now,
        ], (int)($latest['revision'] ?? 0));

        return [
            'result' => $result,
            'gates' => $gates,
            'blockers' => array_values(array_unique($blockers)),
            'expiredCandidates' => $expiredCandidates,
            'heldCandidates' => $heldCandidates,
            'violations' => $violations,
            'reactivatedReferences' => [],
            'revision' => (int)$record['revision'],
            'validatedBy' => $uid,
            'validatedAt' => $now->format(DATE_ATOM),
            'evaluatedAt' => $at,
        ];
    }

    /** Nur abgelaufene Daten (occurredAt + duration <= $at) sind Löschkandidaten. */
    private function isExpired(string $occurredAt, string $durationPeriod, DateTimeImmutable $at): bool {
        if (preg_match('/^P([1-9][0-9]*)([YMD])$/', $durationPeriod, $m) !== 1) {
            return false;
        }
        try {
            $occurred = new DateTimeImmutable($occurredAt);
        } catch (Throwable) {
            return false;
        }
        $expiresAt = $occurred->add(new DateInterval('P' . $m[1] . $m[2]));
        return $expiresAt <= $at;
    }

    /** @param array<string, mixed>|null $row */
    private function serialize(?array $row): ?array {
        if ($row === null) return null;
        foreach (['evaluatedAt', 'createdAt'] as $field) {
            if (($row[$field] ?? null) instanceof DateTimeImmutable) {
                $row[$field] = $row[$field]->format(DATE_ATOM);
            }
        }
        return $row;
    }
}
