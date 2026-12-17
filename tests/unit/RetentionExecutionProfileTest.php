<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Db\RetentionExecutionProfileRepositoryInterface;
use OCA\FlzDataProtection\Tests\Support\FakeL10N;
use OCA\FlzDataProtection\Controller\RetentionExecutionProfileController;
use OCA\FlzDataProtection\Service\RetentionExecutionProfileService;
use OCA\FlzDataProtection\Service\DataProtectionPermissionChecker;
use OCA\FlzDataProtection\Service\PermissionAssignmentsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\IRequest;

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};

$repository = new class implements RetentionExecutionProfileRepositoryInterface {
    public array $rows = [];
    public function latest(): ?array { return $this->rows === [] ? null : $this->rows[array_key_last($this->rows)]; }
    public function history(): array { return $this->rows; }
    public function historyForUid(string $uid, int $limit, int $offset, DateTimeImmutable $asOf): array { return array_slice(array_values(array_filter($this->rows, static fn(array $row): bool => ($row['changedBy'] ?? null) === $uid && ($row['createdAt'] ?? $asOf) <= $asOf)), $offset, $limit); }
    public function append(array $configuration): array { $this->rows[] = $configuration; return $configuration; }
    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array { return []; }
    public function supersededAtOf(int $revision): ?DateTimeImmutable { return null; }
    public function findRevisionForUpdate(int $revision): ?array { return null; }
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool { return false; }
};
$groups = new class implements IGroupManager {
    public function isAdmin(string $uid): bool { return in_array($uid, ['native-admin', 'temporary-admin'], true); }
    public function isInGroup(string $uid, string $gid): bool { return $uid === 'dpo' && $gid === 'Datenschutzbeauftragte'; }
    public function groupExists(string $gid): bool { return $gid === 'Datenschutzbeauftragte'; }
};
$session = new class implements IUserSession {
    public string $uid = 'dpo';
    public function getUser(): ?IUser {
        return new class($this->uid) implements IUser {
            public function __construct(private string $uid) {}
            public function getUID(): string { return $this->uid; }
        };
    }

    public function supersededBefore(DateTimeImmutable $cutoff, int $limit, int $offset): array { return []; }
    public function supersededAtOf(int $revision): ?DateTimeImmutable { return null; }
    public function findRevisionForUpdate(int $revision): ?array { return null; }
    public function deleteIfSuperseded(int $revision, int $maxRevision): bool { return false; }
};
$clock = new class implements ITimeFactory {
    public DateTimeImmutable $value;
    public function __construct() { $this->value = new DateTimeImmutable('2026-10-01T10:00:00+00:00'); }
    public function now(): DateTimeImmutable { return $this->value; }
};

$permissionChecker = new class($session) implements DataProtectionPermissionChecker {
    public function __construct(private IUserSession $session) {}
    public function has(string $permission): bool {
        return $permission === PermissionAssignmentsService::EXECUTION_PROFILE_CONFIGURE
            && $this->session->getUser()?->getUID() === 'dpo';
    }
};
$service = new RetentionExecutionProfileService($repository, $session, $clock, $permissionChecker);
$empty = $service->status();
$assertSame('REVIEW', $empty['action'], 'Eine leere Installation muss REVIEW-only starten.');
$assertSame(true, $empty['setupRequired'], 'Eine leere Installation muss die verpflichtende DPO-Ersteinrichtung ausweisen.');
$assertSame(false, $empty['configurationValid'], 'Eine leere Installation darf nicht als konfiguriert gelten.');
$assertSame(false, $empty['executionAvailable'], 'Die Konfiguration darf keinen Ausführungspfad aktivieren.');
$assertSame(true, $empty['performanceMonitoringProhibited'], 'Das Verbot der Leistungs- und Verhaltenskontrolle ist keine Kundenoption.');

$collective = [
    'profileId' => 'employment_collective_agreement_de',
    'profileRevision' => 'SYNTH-COLLECTIVE-REV-1',
    'legalEvidenceReference' => 'SYNTH-LEGAL-EVIDENCE-1',
    'scopeReference' => 'Beschäftigte Administrationskonten',
    'allAccountsEmployeesConfirmed' => true,
    'purposeReference' => 'IT-Sicherheit und Zugriffsnachweis',
    'necessityAssessmentReference' => '',
    'impactAssessmentReference' => '',
    'safeguardsReference' => 'Keine Leistungs- oder Verhaltenskontrolle',
    'accountCategories' => 'Beschäftigte Administratorinnen und Administratoren',
    'effectiveAt' => '2026-10-01T10:00:00+00:00',
    'legalReviewDueAt' => '2027-09-30T00:00:00+00:00',
    'backupRegularDays' => 365,
    'backupBufferDays' => 5,
    'backupResponsibleParty' => 'Betriebliche IKT',
    'backupScope' => 'Nextcloud-Datenbanksicherung',
    'backupEvidenceReference' => 'BACKUP-EVIDENCE-2026-09',
    'backupEvidenceAt' => '2026-09-30T12:00:00+00:00',
    'backupReviewDueAt' => '2027-03-31T00:00:00+00:00',
    'restoreTestReference' => 'RESTORE-TEST-2026-09',
    'restoreTestedAt' => '2026-09-30T14:00:00+00:00',
    'dpoConfirmed' => true,
    'expectedRevision' => 0,
];

$controller = new RetentionExecutionProfileController(new class implements IRequest {}, $service, new FakeL10N());
$rowsBeforeIncompleteSetup = $repository->rows;
$assertSame(400, $controller->save(['expectedRevision' => 0])->getStatus(), 'Eine unvollständige Ersteinrichtung muss als ungültig abgewiesen werden.');
$assertSame($rowsBeforeIncompleteSetup, $repository->rows, 'Eine unvollständige Ersteinrichtung darf keine Profilrevision erzeugen.');

$saved = $service->save($collective);
$assertSame(1, $saved['configuration']['revision'], 'Die erste gültige Konfiguration muss Revision 1 erhalten.');
$assertSame(false, $saved['setupRequired'], 'Nach der ersten vollständigen Revision darf die Ersteinrichtung nicht weiter als offen gelten.');
$assertSame('dpo', $saved['configuration']['changedBy'], 'Der serverseitige DPO-Akteur muss auditiert werden.');
$assertSame(true, $saved['configurationValid'], 'Eine vollständige und aktuelle Konfiguration muss als gültig erkannt werden.');
$assertSame('REVIEW', $saved['action'], 'Das optionale Rechtsprofil darf keine Löschung aktivieren.');
$assertSame(false, $saved['executionAvailable'], 'Das optionale Rechtsprofil darf den technischen Ausführungspfad nicht steuern.');

$assertSame(200, $controller->show()->getStatus(), 'Der DPO-geschützte Controller liefert den Profilstatus nicht aus.');
$controllerRows = $repository->rows;
$session->uid = 'native-admin';
$assertSame(403, $controller->show()->getStatus(), 'Native Administration konnte den DPO-Profilstatus lesen.');
$assertSame(403, $controller->save([...$collective, 'expectedRevision' => 1])->getStatus(), 'Native Administration konnte den DPO-Profilstatus ändern.');
$assertSame($controllerRows, $repository->rows, 'Eine controllerseitig verweigerte Profilmutation hatte Nebenwirkungen.');
$session->uid = 'dpo';

$before = $repository->rows;
foreach (['ordinary', 'native-admin', 'temporary-admin'] as $uid) {
    $session->uid = $uid;
    try {
        $service->save([...$collective, 'expectedRevision' => 1]);
        throw new RuntimeException('Nicht-DPO konnte die Ausführungskonfiguration ändern: ' . $uid);
    } catch (DomainException) {
    }
    $assertSame($before, $repository->rows, 'Eine verweigerte Mutation hatte Nebenwirkungen: ' . $uid);
}

$session->uid = 'dpo';
$invalidCases = [
    [...$collective, 'profileId' => 'free_text_legal_basis', 'expectedRevision' => 1],
    [...$collective, 'backupRegularDays' => 366, 'expectedRevision' => 1],
    [...$collective, 'backupBufferDays' => 6, 'expectedRevision' => 1],
    [...$collective, 'backupRegularDays' => 365, 'backupBufferDays' => 6, 'expectedRevision' => 1],
    [...$collective, 'dpoConfirmed' => false, 'expectedRevision' => 1],
    [...$collective, 'performanceMonitoringProhibited' => false, 'expectedRevision' => 1],
    [...$collective, 'allAccountsEmployeesConfirmed' => false, 'expectedRevision' => 1],
    [...$collective, 'legalEvidenceReference' => '', 'expectedRevision' => 1],
    [...$collective, 'effectiveAt' => '2026-09-30T00:00:00+00:00', 'expectedRevision' => 1],
    [...$collective, 'legalReviewDueAt' => '2026-10-01T10:00:00+00:00', 'expectedRevision' => 1],
    [...$collective, 'expectedRevision' => 0],
];
foreach ($invalidCases as $index => $invalid) {
    try {
        $service->save($invalid);
        throw new RuntimeException('Ungültige Konfiguration wurde akzeptiert: ' . $index);
    } catch (DomainException|InvalidArgumentException) {
    }
    $assertSame($before, $repository->rows, 'Ungültige Konfiguration hatte Nebenwirkungen: ' . $index);
}

$legitimateInterest = [
    ...$collective,
    'profileId' => 'legitimate_interest_it_security_de',
    'profileRevision' => 'LIA-2026-01',
    'legalEvidenceReference' => 'LIA-ITSEC-2026-01',
    'allAccountsEmployeesConfirmed' => false,
    'necessityAssessmentReference' => 'LIA-NECESSITY-1',
    'impactAssessmentReference' => 'LIA-IMPACT-1',
    'safeguardsReference' => 'LIA-SAFEGUARDS-1',
    'expectedRevision' => 1,
];
$immutableFirstRevision = $repository->rows[0];
$savedInterest = $service->save($legitimateInterest);
$assertSame(2, $savedInterest['configuration']['revision'], 'Das zweite geschlossene Profil muss revisionsgesichert gespeichert werden.');
$assertSame($immutableFirstRevision, $repository->rows[0], 'Eine Folgerevision darf die erste Profilrevision nicht verändern.');

$validLatest = $repository->rows[1];
$repository->rows[1]['legalEvidenceReference'] = '';
$assertSame(false, $service->status()['configurationValid'], 'Ein beschädigter persistierter Pflichtnachweis muss fail-closed werden.');
$assertSame('REVIEW', $service->status()['action'], 'Ein beschädigter persistierter Stand darf nie mehr als REVIEW liefern.');
$assertSame(false, $service->status()['executionAvailable'], 'Ein Rechtsprofil darf unabhängig von seinem Zustand keine Löschung ausführen.');
$repository->rows[1] = $validLatest;
foreach (['effectiveAt', 'backupEvidenceAt', 'restoreTestedAt'] as $missingDate) {
    unset($repository->rows[1][$missingDate]);
    $assertSame(false, $service->status()['configurationValid'], 'Ein fehlender persistierter Pflichtzeitpunkt muss fail-closed werden: ' . $missingDate);
    $repository->rows[1] = $validLatest;
}
$repository->rows[1]['backupEvidenceAt'] = new DateTimeImmutable('2026-10-02T00:00:00+00:00');
$assertSame(false, $service->status()['configurationValid'], 'Ein zukünftiger persistierter Backupnachweis muss fail-closed werden.');
$repository->rows[1] = $validLatest;
$repository->rows[1]['restoreTestedAt'] = new DateTimeImmutable('2026-10-02T00:00:00+00:00');
$assertSame(false, $service->status()['configurationValid'], 'Ein zukünftiger persistierter Restorenachweis muss fail-closed werden.');
$repository->rows[1] = $validLatest;

$clock->value = new DateTimeImmutable('2027-10-01T00:00:00+00:00');
$stale = $service->status();
$assertSame(false, $stale['configurationValid'], 'Ein fälliger Review muss fail-closed werden.');
$assertSame('REVIEW', $stale['action'], 'Ein fälliger Review darf nie mehr als REVIEW liefern.');
$assertSame(false, $stale['executionAvailable'], 'Ein fälliger Review darf keinen Ausführungspfad eröffnen.');

if (method_exists($service, 'execute') || method_exists($service, 'delete')) {
    throw new RuntimeException('Der Konfigurationsservice darf keinen Retention-Ausführungspfad enthalten.');
}
if (method_exists(RetentionExecutionProfileRepositoryInterface::class, 'update')
    || method_exists(RetentionExecutionProfileRepositoryInterface::class, 'delete')) {
    throw new RuntimeException('Die Profilablage darf keinen appseitigen Änderungs- oder Löschpfad für bestehende Revisionen anbieten.');
}

echo "Retention execution profile tests passed.\n";
