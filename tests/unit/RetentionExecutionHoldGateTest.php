<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\PublicApi\V2\RegisterRetentionExecutionProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionCandidate;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPage;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPolicy;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProviderDescriptor;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionResult;
use OCA\FlzDataProtection\Service\RetentionExecutionCoordinator;
use OCA\FlzDataProtection\Service\RetentionExecutionProfileStatus;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;

$logger = new class implements LoggerInterface {
    public array $records = [];
    public function emergency(string|\Stringable $message, array $context = []): void { $this->log('emergency', $message, $context); }
    public function alert(string|\Stringable $message, array $context = []): void { $this->log('alert', $message, $context); }
    public function critical(string|\Stringable $message, array $context = []): void { $this->log('critical', $message, $context); }
    public function error(string|\Stringable $message, array $context = []): void { $this->log('error', $message, $context); }
    public function warning(string|\Stringable $message, array $context = []): void { $this->log('warning', $message, $context); }
    public function notice(string|\Stringable $message, array $context = []): void { $this->log('notice', $message, $context); }
    public function info(string|\Stringable $message, array $context = []): void { $this->log('info', $message, $context); }
    public function debug(string|\Stringable $message, array $context = []): void { $this->log('debug', $message, $context); }
    public function log(mixed $level, string|\Stringable $message, array $context = []): void { $this->records[] = [$level, (string)$message, $context]; }
};

$holds = new class implements RetentionHoldRepositoryInterface {
    /** @var array<string, array<string, mixed>> */
    public array $held = [];
    public bool $fail = false;
    public function activeFor(string $policyId, string $recordReference): ?array
    {
        if ($this->fail) {
            throw new RuntimeException('hold backend unavailable');
        }
        return $this->held[$policyId . '|' . $recordReference] ?? null;
    }
    public function place(string $policyId, string $recordReference, string $reasonCode, string $evidenceReference, string $placedBy, DateTimeImmutable $placedAt, DateTimeImmutable $reviewDueAt): int
    {
        $this->held[$policyId . '|' . $recordReference] = ['id' => count($this->held) + 1];
        return count($this->held);
    }
    public function releaseActive(string $policyId, string $recordReference, string $releasedBy, DateTimeImmutable $releasedAt): bool
    {
        if (isset($this->held[$policyId . '|' . $recordReference])) {
            unset($this->held[$policyId . '|' . $recordReference]);
            return true;
        }
        return false;
    }
};

$provider = new class implements RetentionExecutionProvider {
    public int $plans = 0;
    public int $executions = 0;
    /** @var list<string> */
    public array $executedReferences = [];
    /** @var list<string> */
    public array $plannedHeld = [];
    public function descriptor(): RetentionExecutionProviderDescriptor { return new RetentionExecutionProviderDescriptor('flzrooms', 'Filzmann Raumplaner', '2.0', 100); }
    public function policies(): array { return [new RetentionExecutionPolicy('room_booking_delete', 'Raumbuchungen', 'Löschung', 'COMPLETED_AT', 'P1Y', 'DELETE', '2.1')]; }
    public function plan(RetentionExecutionRequest $request): RetentionExecutionPage {
        $this->plans++;
        $candidate = static fn(string $ref): RetentionExecutionCandidate => new RetentionExecutionCandidate($request->policyId(), $ref, '2025-01-01T00:00:00+00:00', 'DELETE', $request->policyVersion(), 'token-' . $ref);
        return new RetentionExecutionPage(
            [$candidate('booking:held'), $candidate('booking:free')],
            $this->plannedHeld,
        );
    }
    public function execute(RetentionExecutionBatch $batch): RetentionExecutionResult {
        $this->executions++;
        $deleted = [];
        foreach ($batch->candidates() as $candidate) {
            $this->executedReferences[] = $candidate->reference();
            $deleted[] = $candidate->reference();
        }
        return new RetentionExecutionResult($deleted, [], [], []);
    }
};

$events = new class($provider) implements IEventDispatcher {
    public function __construct(private RetentionExecutionProvider $provider) {}
    public function dispatchTyped(Event $event): Event {
        if (!$event instanceof RegisterRetentionExecutionProvidersEvent) throw new RuntimeException('Unexpected event.');
        $event->register($this->provider);
        return $event;
    }
};

$profile = new class implements RetentionExecutionProfileStatus {
    public array $status = [
        'executionAvailable' => true,
        'configuration' => ['approvedPolicyIds' => ['flzrooms:room_booking_delete']],
    ];
    public function status(): array { return $this->status; }
};

$coordinator = new RetentionExecutionCoordinator($events, $profile, $holds, $logger);

// 1. Aktiver Hold sperrt den Kandidaten zentral: er darf den Batch nie erreichen,
//    auch wenn der Provider ihn fälschlich als Kandidat führt (activeFor-Prüfung).
$holds->held['room_booking_delete|booking:held'] = ['id' => 7, 'reason_code' => 'legal_hold'];
$provider->plannedHeld = ['booking:held'];
$report = $coordinator->run('2026-09-29T10:00:00+00:00');
if ($provider->executedReferences !== ['booking:free']) {
    throw new RuntimeException('Ein aktiver Hold hat einen V2-Kandidaten nicht vor der destruktiven Aktion gesperrt: ' . json_encode($provider->executedReferences));
}
if (($report['providers']['flzrooms']['policies']['room_booking_delete']['held'] ?? null) !== 1
    || ($report['providers']['flzrooms']['policies']['room_booking_delete']['deleted'] ?? null) !== 1) {
    throw new RuntimeException('Gehaltene und gelöschte Kandidaten werden nicht korrekt ausgewiesen: ' . json_encode($report['providers']['flzrooms']['policies'] ?? null));
}

// 2. Provider meldet den Hold nicht in heldReferences — der Koordinator muss trotzdem sperren.
$provider->plannedHeld = [];
$provider->executedReferences = [];
$report = $coordinator->run('2026-09-29T10:00:00+00:00');
if ($provider->executedReferences !== ['booking:free']) {
    throw new RuntimeException('Die zentrale Hold-Auswertung verlässt sich auf die Provider-Meldung statt auf activeFor.');
}
if (($report['providers']['flzrooms']['policies']['room_booking_delete']['held'] ?? null) !== 1) {
    throw new RuntimeException('Zentral per activeFor erkannte Holds fehlen im Laufbericht.');
}

// 3. Alle Kandidaten gehalten: execute() darf gar nicht aufgerufen werden (keine destruktive Aktion).
$holds->held['room_booking_delete|booking:free'] = ['id' => 8];
$provider->executedReferences = [];
$executionsBefore = $provider->executions;
$report = $coordinator->run('2026-09-29T10:00:00+00:00');
if ($provider->executions !== $executionsBefore || $provider->executedReferences !== []) {
    throw new RuntimeException('Bei vollständig gehaltener Charge wurde execute() trotzdem aufgerufen.');
}
if (($report['providers']['flzrooms']['policies']['room_booking_delete']['held'] ?? null) !== 2
    || ($report['providers']['flzrooms']['policies']['room_booking_delete']['deleted'] ?? null) !== 0) {
    throw new RuntimeException('Ein rein gehaltener Lauf darf keine Löschung melden.');
}
unset($holds->held['room_booking_delete|booking:free']);

// 4. Hold-Repository-Fehler ist fail-closed: kein execute(), Lauf fehlgeschlagen, datensparsam protokolliert.
$holds->fail = true;
$provider->executedReferences = [];
$executionsBefore = $provider->executions;
$failed = $coordinator->run('2026-09-29T10:00:00+00:00');
if ($provider->executions !== $executionsBefore || $provider->executedReferences !== []) {
    throw new RuntimeException('Trotz Hold-Repository-Fehler wurde execute() aufgerufen.');
}
if (($failed['status'] ?? null) !== 'failed'
    || ($failed['diagnosticCode'] ?? null) !== 'provider_execution_failed'
    || ($failed['providers']['flzrooms']['status'] ?? null) !== 'failed') {
    throw new RuntimeException('Ein Hold-Repository-Fehler muss den Lauf fail-closed fehlschlagen lassen: ' . json_encode($failed));
}
if (str_contains(json_encode($logger->records, JSON_THROW_ON_ERROR), 'hold backend unavailable')) {
    throw new RuntimeException('Der Hold-Fehler darf nicht mit internen Details protokolliert werden.');
}
$holds->fail = false;

// 5. Nach Hold-Release ist der Kandidat wieder ausführbar (Wiederholbarkeit des Laufs).
$holds->releaseActive('room_booking_delete', 'booking:held', 'dpo', new DateTimeImmutable('2026-09-29T11:00:00+00:00'));
$provider->executedReferences = [];
$coordinator->run('2026-09-29T12:00:00+00:00');
if ($provider->executedReferences !== ['booking:held', 'booking:free']) {
    throw new RuntimeException('Nach Hold-Release wurde der freigegebene Kandidat nicht erneut ausgeführt: ' . json_encode($provider->executedReferences));
}

echo "Retention execution hold gate tests passed.\n";
