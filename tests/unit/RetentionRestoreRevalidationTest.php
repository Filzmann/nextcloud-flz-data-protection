<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionRestoreRevalidationRepositoryInterface;
use OCA\FlzDataProtection\PublicApi\V2\RegisterRetentionExecutionProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionCandidate;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPage;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionPolicy;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProvider;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionProviderDescriptor;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionResult;
use OCA\FlzDataProtection\Service\RetentionExecutionProfileStatus;
use OCA\FlzDataProtection\Service\RetentionRestoreRevalidationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};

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

$repository = new class implements RetentionRestoreRevalidationRepositoryInterface {
    /** @var list<array<string, mixed>> */
    public array $rows = [];
    public bool $injectConflict = false;
    public function latest(): ?array { return $this->rows === [] ? null : $this->rows[array_key_last($this->rows)]; }
    public function history(): array { return $this->rows; }
    public function appendIfCurrent(array $record, int $expectedRevision): array {
        $actual = (int)($this->latest()['revision'] ?? 0);
        if ($actual !== $expectedRevision || $this->injectConflict) {
            throw new DomainException('Die Wiederherstellungs-Revalidierung wurde zwischenzeitlich geändert.');
        }
        $record['revision'] = $expectedRevision + 1;
        $this->rows[] = $record;
        return $record;
    }
};

$holds = new class implements RetentionHoldRepositoryInterface {
    /** @var array<string, array<string, mixed>> */
    public array $held = [];
    public bool $fail = false;
    public function activeFor(string $policyId, string $recordReference): ?array
    {
        if ($this->fail) throw new RuntimeException('hold backend unavailable');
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

$provider = new class implements RetentionExecutionProvider {
    public int $plans = 0;
    public int $executions = 0;
    /** @var list<RetentionExecutionPage> */
    public array $planQueue = [];
    public function descriptor(): RetentionExecutionProviderDescriptor { return new RetentionExecutionProviderDescriptor('flzrooms', 'Filzmann Raumplaner', '2.0', 100); }
    public function policies(): array { return [new RetentionExecutionPolicy('room_booking_delete', 'Raumbuchungen', 'Löschung', 'COMPLETED_AT', 'P1Y', 'DELETE', '2.1')]; }
    public function plan(RetentionExecutionRequest $request): RetentionExecutionPage {
        $this->plans++;
        if ($this->planQueue !== []) return array_shift($this->planQueue);
        return new RetentionExecutionPage();
    }
    public function execute(RetentionExecutionBatch $batch): RetentionExecutionResult { $this->executions++; return new RetentionExecutionResult([], [], [], []); }
};

$events = new class($provider) implements IEventDispatcher {
    public function __construct(private RetentionExecutionProvider $provider) {}
    public function dispatchTyped(Event $event): Event {
        if (!$event instanceof RegisterRetentionExecutionProvidersEvent) throw new RuntimeException('Unexpected event.');
        $event->register($this->provider);
        return $event;
    }
};

$activation = new class implements RetentionExecutionProfileStatus {
    public array $status = [
        'executionAvailable' => true,
        'blockers' => [],
        'configuration' => ['revision' => 3, 'approvedPolicyIds' => ['flzrooms:room_booking_delete']],
    ];
    public function status(): array { return $this->status; }
};

$groups = new class implements IGroupManager {
    public function isAdmin(string $uid): bool { return $uid === 'native-admin'; }
    public function isInGroup(string $uid, string $gid): bool { return $uid === 'dpo-user' && $gid === 'Datenschutzbeauftragte'; }
    public function groupExists(string $gid): bool { return true; }
};
$session = new class implements IUserSession {
    public string $uid = 'native-admin';
    public function getUser(): ?IUser {
        if ($this->uid === '') return null;
        return new class($this->uid) implements IUser {
            public function __construct(private string $uid) {}
            public function getUID(): string { return $this->uid; }
        };
    }
};
$clock = new class implements ITimeFactory {
    public function now(): DateTimeImmutable { return new DateTimeImmutable('2026-12-19T10:00:00+00:00'); }
};

$service = new RetentionRestoreRevalidationService($activation, $events, $holds, $repository, $groups, $session, $clock, $logger);

// --- Berechtigung: deny by default, nur native Admins dürfen revalidieren ---
$assertSame(true, $service->canRevalidate(), 'Ein nativer Admin muss die Post-Restore-Revalidierung auslösen dürfen.');
$session->uid = 'dpo-user';
$assertSame(false, $service->canRevalidate(), 'Ein DPO-Gruppenmitglied ohne nativen Adminstatus darf die technische Revalidierung nicht auslösen.');
$rowsBefore = $repository->rows;
try {
    $service->revalidate('2026-12-19T10:00:00+00:00');
    throw new RuntimeException('Ein Nicht-Admin konnte die Post-Restore-Revalidierung auslösen.');
} catch (DomainException) {
}
$assertSame($rowsBefore, $repository->rows, 'Eine verweigerte Revalidierung hatte Nebenwirkungen.');
$session->uid = '';
$assertSame(false, $service->canRevalidate(), 'Anonyme Aufrufe dürfen nicht revalidieren.');
$session->uid = 'native-admin';

// --- Positivlauf: alle Gates grün, Dry Run plant abgelaufene Daten erneut (nie reaktiviert) ---
$expired = new RetentionExecutionCandidate('room_booking_delete', 'booking:17', '2025-01-01T00:00:00+00:00', 'DELETE', '2.1', 'token-17');
$holds->held['room_booking_delete|booking:18'] = ['id' => 9];
$provider->planQueue = [new RetentionExecutionPage([$expired], ['booking:18'])];
$report = $service->revalidate('2026-12-19T10:00:00+00:00');
$assertSame('passed', $report['result'], 'Ein gesunder Post-Restore-Zustand muss als passed revalidiert werden: ' . json_encode($report));
$assertSame(['activation'=>true,'policy'=>true,'providerCompatibility'=>true,'trigger'=>true,'holds'=>true,'expiry'=>true], $report['gates'], 'Nicht alle Revalidierungs-Gates wurden einzeln geprüft.');
$assertSame(['booking:17'], $report['expiredCandidates'], 'Abgelaufene (z. B. wiederhergestellte) Datensätze müssen erneut als Löschkandidaten geplant werden.');
$assertSame(['booking:18'], $report['heldCandidates'], 'Gehaltene Datensätze müssen in der Revalidierung sichtbar bleiben.');
$assertSame([], $report['reactivatedReferences'], 'Die Revalidierung darf niemals Datensätze reaktivieren.');
$assertSame(0, $provider->executions, 'Die Revalidierung ist ein reiner Dry Run und darf execute() nicht aufrufen.');
$assertSame(1, count($repository->rows), 'Die Revalidierung muss revisionsgesichert persistiert werden.');
$assertSame('passed', $repository->rows[0]['result'], 'Der persistierte Nachweis muss das Ergebnis revisionsgesichert halten.');
$assertSame('native-admin', $repository->rows[0]['validatedBy'], 'Der revalidierende native Admin muss auditiert werden.');
$assertSame(3, $repository->rows[0]['activationRevision'], 'Der geprüfte Aktivierungsstand muss im Nachweis referenziert werden.');
$assertSame(1, $report['revision'], 'Die Revalidierung muss die Persistenz-Revision melden.');

// --- Wiederholung: zweite Revalidierung hängt als Revision 2 an (append-only) ---
$provider->planQueue = [new RetentionExecutionPage([$expired], [])];
$again = $service->revalidate('2026-12-19T11:00:00+00:00');
$assertSame(2, $again['revision'], 'Wiederholte Revalidierungen müssen append-only fortgeschrieben werden.');
$assertSame(2, count($repository->history()), 'Die Revalidierungshistorie muss vollständig bleiben.');

// --- Post-Restore fail-closed: überfällige technische Verifikation (z. B. aus einem alten Backup) ---
$activation->status = [
    'executionAvailable' => false,
    'blockers' => ['technical_verification_due'],
    'configuration' => ['revision' => 3, 'approvedPolicyIds' => ['flzrooms:room_booking_delete']],
];
$provider->planQueue = [];
$plansBefore = $provider->plans;
$blocked = $service->revalidate('2026-12-19T12:00:00+00:00');
$assertSame('failed', $blocked['result'], 'Eine nach Restore überfällige Aktivierung darf nicht als passed gelten.');
$assertSame(false, $blocked['gates']['activation'], 'Das Aktivierungs-Gate muss nach Restore erneut fail-closed prüfen.');
$assertSame(['activation_not_available'], $blocked['blockers'], 'Der Blocker muss diagnostizierbar sein.');
$assertSame([], $blocked['expiredCandidates'], 'Ohne gültige Aktivierung darf nichts geplant werden.');
$assertSame($plansBefore, $provider->plans, 'Ohne gültige Aktivierung darf kein Provider-Dry-Run laufen.');
$assertSame('failed', $repository->rows[array_key_last($repository->rows)]['result'], 'Auch ein fehlgeschlagener Post-Restore-Nachweis muss persistiert werden.');

// --- Provider-Vertragsverletzung: Kandidat mit aktivem Hold in der Planliste ---
$activation->status = [
    'executionAvailable' => true,
    'blockers' => [],
    'configuration' => ['revision' => 3, 'approvedPolicyIds' => ['flzrooms:room_booking_delete']],
];
$holds->held['room_booking_delete|booking:19'] = ['id' => 10];
$violating = new RetentionExecutionCandidate('room_booking_delete', 'booking:19', '2025-01-01T00:00:00+00:00', 'DELETE', '2.1', 'token-19');
$provider->planQueue = [new RetentionExecutionPage([$violating], [])];
$violation = $service->revalidate('2026-12-19T12:00:00+00:00');
$assertSame('failed', $violation['result'], 'Ein Provider, der gehaltene Kandidaten plant, muss fail-closed auffallen.');
$assertSame(false, $violation['gates']['holds'], 'Das Hold-Gate muss bei Vertragsverletzung fehlschlagen.');
$assertSame(['room_booking_delete|booking:19'], $violation['violations'], 'Die Hold-Verletzung muss datensparsam benannt werden.');

// --- Expiry-Gate: nicht abgelaufener Kandidat darf nicht geplant werden ---
$holds->held = [];
$future = new RetentionExecutionCandidate('room_booking_delete', 'booking:20', '2026-06-01T00:00:00+00:00', 'DELETE', '2.1', 'token-20');
$provider->planQueue = [new RetentionExecutionPage([$future], [])];
$notExpired = $service->revalidate('2026-12-19T12:00:00+00:00');
$assertSame('failed', $notExpired['result'], 'Ein nicht abgelaufener Kandidat darf in der Revalidierung nicht durchgehen.');
$assertSame(false, $notExpired['gates']['expiry'], 'Das Expiry-Gate muss nicht abgelaufene Daten erkennen.');
$assertSame([], $notExpired['expiredCandidates'], 'Nicht abgelaufene Daten dürfen nicht als Löschkandidaten erscheinen.');

// --- Unbekannte genehmigte Policy: Policy-Gate fail-closed ---
$activation->status = [
    'executionAvailable' => true,
    'blockers' => [],
    'configuration' => ['revision' => 3, 'approvedPolicyIds' => ['flzrooms:unknown_policy']],
];
$provider->planQueue = [];
$uncovered = $service->revalidate('2026-12-19T12:00:00+00:00');
$assertSame('failed', $uncovered['result'], 'Nicht gedeckte genehmigte Policies müssen fail-closed blockieren.');
$assertSame(false, $uncovered['gates']['policy'], 'Das Policy-Gate muss die Abdeckung erneut prüfen.');

// --- Hold-Repository-Fehler während des Dry Runs: fail-closed ---
$activation->status = [
    'executionAvailable' => true,
    'blockers' => [],
    'configuration' => ['revision' => 3, 'approvedPolicyIds' => ['flzrooms:room_booking_delete']],
];
$holds->fail = true;
$provider->planQueue = [new RetentionExecutionPage([$expired], [])];
$holdFailure = $service->revalidate('2026-12-19T12:00:00+00:00');
$holds->fail = false;
$assertSame('failed', $holdFailure['result'], 'Ein Hold-Repository-Fehler muss die Revalidierung fail-closed fehlschlagen lassen.');
$assertSame(false, $holdFailure['gates']['holds'], 'Das Hold-Gate darf bei Repository-Fehler nicht grün sein.');
if (str_contains(json_encode($logger->records, JSON_THROW_ON_ERROR), 'hold backend unavailable')) {
    throw new RuntimeException('Interne Hold-Fehlerdetails dürfen nicht protokolliert werden.');
}

// --- Konkurrenz: appendIfCurrent-Konflikt bleibt ohne Nebenwirkung ---
$repository->injectConflict = true;
try {
    $service->revalidate('2026-12-19T13:00:00+00:00');
    throw new RuntimeException('Ein Revalidierungskonflikt wurde nicht abgewiesen.');
} catch (DomainException) {
}
$repository->injectConflict = false;

// --- status(): Historie ohne Schreibzugriff ---
$status = $service->status();
$assertSame(count($repository->rows), count($status['history']), 'Die Revalidierungshistorie muss vollständig lesbar sein.');

echo "Retention restore revalidation tests passed.\n";
