<?php

declare(strict_types=1);

// DDEV-Runtime-Smoke für Retention-V2 (DP-09): echte MariaDB-Transaktion, Hold,
// Token/Stale, Wiederholung ohne Lost-Update, Koordinator fail-closed ohne
// technische Aktivierung, Restore-Quarantäne (simulierter Backup-Restore:
// wiederhergestellte Adminfreigabe wird nicht reaktiviert, Datensatz wird
// erneut geplant und gelöscht) sowie Blocker bei veralteter Restore-Verifikation.
// Synthetische Daten, am Ende aufgeräumt.

if (PHP_SAPI !== 'cli' || !isset($argv[1]))
{
    exit(2);
}
define('OC_CONSOLE', true);
require rtrim($argv[1], '/') . '/lib/base.php';
set_exception_handler(static function (Throwable $error): void
{
    fwrite(STDERR, 'Retention-V2-Smoke Exception: ' . $error::class . ': ' . $error->getMessage() . ' @ ' . $error->getFile() . ':' . $error->getLine() . PHP_EOL . $error->getTraceAsString() . PHP_EOL);
    exit(1);
});

use OCA\FlzDataProtection\Db\DataProtectionAdminAccessHistoryRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\Privacy\AdminHistoryRetentionExecutionProvider;
use OCA\FlzDataProtection\Service\RetentionExecutionActivationService;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionBatch;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionCandidate;
use OCA\FlzDataProtection\PublicApi\V2\RetentionExecutionRequest;
use OCA\FlzDataProtection\Service\RetentionExecutionCoordinator;
use OCP\IDBConnection;
use OCP\Server;

$fail = static function (string $message): void {
    fwrite(STDERR, 'SMOKE-FAIL: ' . $message . PHP_EOL);
    exit(1);
};

$db = Server::get(IDBConnection::class);
$provider = Server::get(AdminHistoryRetentionExecutionProvider::class);
$holds = Server::get(RetentionHoldRepositoryInterface::class);
$coordinator = Server::get(RetentionExecutionCoordinator::class);

$policyId = AdminHistoryRetentionExecutionProvider::POLICY_ID;
$now = new DateTimeImmutable('now');
$old = $now->sub(new DateInterval('P7M'));
$recent = $now->sub(new DateInterval('P1M'));

// Synthetische, beendete Adminfreigaben über den app-eigenen Schreibpfad
// einspielen (7 Monate / 1 Monat alt) und Row-IDs aus der Historie lesen.
$seed = static function (string $uid, DateTimeImmutable $endsAt) use ($db): int {
    $start = $endsAt->sub(new DateInterval('P1D'));
    $db->executeStatement(
        'INSERT INTO `*PREFIX*flz_dp_admin_access` (target_uid, granted_by, starts_at, ends_at, revoked_at, revoked_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$uid, 'smoke-grantor', $start, $endsAt, $endsAt, 'smoke-revoker', $endsAt],
        [
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
        ]
    );
    return (int)$db->lastInsertId('*PREFIX*flz_dp_admin_access');
};
$idA = $seed('smoke-a', $old);
$idB = $seed('smoke-b', $old);
$idC = $seed('smoke-c', $recent); // nicht fällig
$seeded = [$idA, $idB, $idC];

$cleanup = static function () use ($db, $seeded, $holds, $policyId): void {
    foreach ($seeded as $id) {
        $qb = $db->getQueryBuilder();
        $qb->delete('flz_dp_admin_access')->where($qb->expr()->eq('id', $qb->createNamedParameter($id, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeStatement();
        $qb = $db->getQueryBuilder();
        $qb->delete('flz_dp_retention_holds')
            ->where($qb->expr()->eq('policy_id', $qb->createNamedParameter($policyId)))
            ->andWhere($qb->expr()->eq('record_ref', $qb->createNamedParameter('admin-grant:' . $id)))
            ->executeStatement();
    }
    $qb = $db->getQueryBuilder();
    $qb->delete('flz_dp_retention_exec')
        ->where($qb->expr()->eq('changed_by', $qb->createNamedParameter('smoke-dpo')))
        ->executeStatement();
};

try {
    $request = new RetentionExecutionRequest($policyId, '2.0', $now->format(DATE_ATOM), 50);

    // 1. Plan: zwei fällige Kandidaten, einer nicht fällig.
    $page = $provider->plan($request);
    $refs = array_map(static fn($c) => $c->reference(), $page->candidates());
    sort($refs);
    $refs === ['admin-grant:' . $idA, 'admin-grant:' . $idB] || $fail('plan lieferte nicht genau die zwei fälligen Kandidaten: ' . json_encode($refs));

    // 2. Hold auf einen Kandidaten -> Plan meldet held, Kandidat fehlt.
    $holds->place($policyId, 'admin-grant:' . $idA, 'LEGAL_HOLD', 'smoke-evidence-1', 'smoke-dpo', $now, $now->add(new DateInterval('P30D')));
    $page = $provider->plan($request);
    $refs = array_map(static fn($c) => $c->reference(), $page->candidates());
    $refs === ['admin-grant:' . $idB] || $fail('hold wurde im Plan nicht berücksichtigt: ' . json_encode($refs));
    in_array('admin-grant:' . $idA, $page->heldReferences(), true) || $fail('held-Liste enthält den gehhaltenen Kandidaten nicht');

    // 3. Execute: nur der nicht gehaltene Datensatz wird gelöscht (echte Transaktion).
    $result = $provider->execute(new RetentionExecutionBatch($request, $page->candidates()));
    $result->deletedReferences() === ['admin-grant:' . $idB] || $fail('execute deleted mismatch: ' . json_encode($result->deletedReferences()));
    $result->heldReferences() === [] && $result->failedReferences() === [] || $fail('execute held/failed nicht leer');
    $qb = $db->getQueryBuilder();
    $gone = $qb->select('id')->from('flz_dp_admin_access')->where($qb->expr()->eq('id', $qb->createNamedParameter($idB, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
    $gone === false || $fail('Datensatz admin-grant:' . $idB . ' existiert nach DELETE noch');
    $qb = $db->getQueryBuilder();
    $kept = $qb->select('id')->from('flz_dp_admin_access')->where($qb->expr()->eq('id', $qb->createNamedParameter($idA, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
    $kept !== false || $fail('gehaltener Datensatz admin-grant:' . $idA . ' wurde trotz Hold gelöscht');

    // 4. Wiederholung desselben Batches: stale, kein Lost Update, kein Fehler.
    $again = $provider->execute(new RetentionExecutionBatch($request, $page->candidates()));
    $again->deletedReferences() === [] && in_array('admin-grant:' . $idB, $again->staleReferences(), true) || $fail('Wiederholung nicht stale: ' . json_encode($again->staleReferences()));

    // 5. Manipulierter Token -> stale, Datensatz bleibt.
    $tampered = new RetentionExecutionCandidate($policyId, 'admin-grant:' . $idA, $old->format(DATE_ATOM), 'DELETE', '2.0', 'tampered-token');
    $res = $provider->execute(new RetentionExecutionBatch($request, [$tampered]));
    in_array('admin-grant:' . $idA, $res->staleReferences(), true) || $fail('manipulierter Token nicht als stale abgelehnt');
    $qb = $db->getQueryBuilder();
    $kept = $qb->select('id')->from('flz_dp_admin_access')->where($qb->expr()->eq('id', $qb->createNamedParameter($idA, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
    $kept !== false || $fail('Datensatz trotz manipuliertem Token gelöscht');

    // 6. Hold aufheben -> Kandidat wird fällig und löschbar.
    $holds->releaseActive($policyId, 'admin-grant:' . $idA, 'smoke-dpo', $now) || $fail('Hold-Release fehlgeschlagen');
    $page = $provider->plan($request);
    $refs = array_map(static fn($c) => $c->reference(), $page->candidates());
    in_array('admin-grant:' . $idA, $refs, true) || $fail('nach Hold-Release kein Kandidat: ' . json_encode($refs));
    $result = $provider->execute(new RetentionExecutionBatch($request, $page->candidates()));
    in_array('admin-grant:' . $idA, $result->deletedReferences(), true) || $fail(' nach Hold-Release nicht gelöscht: ' . json_encode($result->deletedReferences()));

    // 7. Koordinator ohne technische Aktivierung: fail-closed (blocked), keine Löschung.
    $qb = $db->getQueryBuilder();
    $before = $qb->select('id')->from('flz_dp_admin_access')->where($qb->expr()->eq('id', $qb->createNamedParameter($idC, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
    $before !== false || $fail('Seed-Datensatz smoke-c fehlt unerwartet');
    $run = $coordinator->run($now->format(DATE_ATOM));
    (($run['status'] ?? null) === 'blocked') || $fail('Koordinator ohne Aktivierung nicht blocked: ' . json_encode($run['status'] ?? null));
    $qb = $db->getQueryBuilder();
    $still = $qb->select('id')->from('flz_dp_admin_access')->where($qb->expr()->eq('id', $qb->createNamedParameter($idC, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
    $still !== false || $fail('nicht fälliger Datensatz wurde trotz blocked Koordinator gelöscht');

    // 8. Restore-Quarantäne: simulierter Backup-Restore des soeben gelöschten Datensatzes.
    $db->executeStatement(
        'INSERT INTO `*PREFIX*flz_dp_admin_access` (id, target_uid, granted_by, starts_at, ends_at, revoked_at, revoked_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$idA, 'smoke-a', 'smoke-grantor', $old->sub(new DateInterval('P1D')), $old, $old, 'smoke-revoker', $old],
        [
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
        ]
    );
    $history = Server::get(DataProtectionAdminAccessHistoryRepositoryInterface::class);
    $history->activeFor('smoke-a', $now) === null || $fail('wiederhergestellte Adminfreigabe darf niemals reaktiviert werden');
    $page = $provider->plan($request);
    $refs = array_map(static fn($c) => $c->reference(), $page->candidates());
    in_array('admin-grant:' . $idA, $refs, true) || $fail('nach Restore wurde der Datensatz nicht erneut als Kandidat eingeplant: ' . json_encode($refs));
    $result = $provider->execute(new RetentionExecutionBatch($request, $page->candidates()));
    in_array('admin-grant:' . $idA, $result->deletedReferences(), true) || $fail('wiederhergestellter Datensatz wurde nicht erneut gelöscht: ' . json_encode($result->deletedReferences()));
    $qb = $db->getQueryBuilder();
    $gone = $qb->select('id')->from('flz_dp_admin_access')->where($qb->expr()->eq('id', $qb->createNamedParameter($idA, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))->executeQuery()->fetchOne();
    $gone === false || $fail('wiederhergestellter Datensatz existiert nach erneutem DELETE noch');

    // 9. Veraltete Restore-/Backup-Verifikation stoppt weitere DELETE-Läufe (fail-closed).
    $recommended = (new ReflectionClass(RetentionExecutionActivationService::class))->getConstant('RECOMMENDED_POLICY_IDS');
    $db->executeStatement(
        'INSERT INTO `*PREFIX*flz_dp_retention_exec` (revision, enabled, approved_policy_ids, backup_regular_days, backup_buffer_days, backup_verified_at, restore_verified_at, verification_due_at, changed_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [1, true, json_encode($recommended, JSON_THROW_ON_ERROR), 30, 5, $now->sub(new DateInterval('P30D')), $now->sub(new DateInterval('P30D')), $now->sub(new DateInterval('P1D')), 'smoke-dpo', $now->sub(new DateInterval('P30D'))],
        [
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_BOOL,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR,
            \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
        ]
    );
    $activation = Server::get(RetentionExecutionActivationService::class);
    $status = $activation->status();
    in_array('technical_verification_due', $status['blockers'] ?? [], true) || $fail('veraltete Verifikation erzeugt nicht den Blocker technical_verification_due: ' . json_encode($status['blockers'] ?? null));
    ($status['executionAvailable'] ?? true) === false || $fail('veraltete Verifikation darf executionAvailable nicht erlauben');
    $run = $coordinator->run($now->format(DATE_ATOM));
    (($run['status'] ?? null) === 'blocked') || $fail('Koordinator trotz veralteter Verifikation nicht blocked: ' . json_encode($run['status'] ?? null));

    echo json_encode([
        'plan_candidates' => 2,
        'hold_blocked' => 'admin-grant:' . $idA,
        'deleted' => ['admin-grant:' . $idB, 'admin-grant:' . $idA],
        'repeat_stale' => true,
        'tampered_token_stale' => true,
        'coordinator_blocked_without_activation' => true,
        'restore_quarantine' => [
            'restored_grant_not_reactivated' => true,
            'restored_record_replanned' => true,
            'restored_record_deleted_again' => 'admin-grant:' . $idA,
        ],
        'stale_verification_blocker' => 'technical_verification_due',
        'db' => 'mariadb-runtime',
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    echo "RETENTION-V2-DDEV-SMOKE OK", PHP_EOL;
} finally {
    $cleanup();
}
