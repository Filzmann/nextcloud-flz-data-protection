<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$interfacePath = $root . '/lib/Db/RetentionRestoreRevalidationRepositoryInterface.php';
$repositoryPath = $root . '/lib/Db/RetentionRestoreRevalidationRepository.php';
if (!is_file($interfacePath) || !is_file($repositoryPath)) {
    throw new RuntimeException('Die append-only Revalidierungs-Ablage fehlt.');
}
$interface = (string)file_get_contents($interfacePath);
$repository = (string)file_get_contents($repositoryPath);

foreach (['latest(', 'history(', 'appendIfCurrent('] as $contract) {
    if (!str_contains($interface, $contract)) {
        throw new RuntimeException('Revalidierungs-Repositoryvertrag fehlt: ' . $contract);
    }
}
foreach ([
    "'flz_dp_retention_restore'", 'createPositionalParameter(', 'executeStatement()',
    'REASON_UNIQUE_CONSTRAINT_VIOLATION', 'DomainException',
    "'revision' => \$expectedRevision + 1",
] as $contract) {
    if (!str_contains($repository, $contract)) {
        throw new RuntimeException('Atomarer Revalidierungs-Repositoryvertrag fehlt: ' . $contract);
    }
}
// Append-only: bestehende Nachweise (z. B. synthetische Bestandsdaten nach einem
// Upgrade) dürfen nie verändert oder gelöscht werden.
if (preg_match('/function\s+(update|delete)\s*\(/i', $repository) === 1) {
    throw new RuntimeException('Die Revalidierungs-Ablage darf keinen Update- oder Löschpfad anbieten.');
}
if (str_contains($repository, 'catch (Throwable')) {
    throw new RuntimeException('Beliebige technische Fehler dürfen nicht als fachlicher Konkurrenzkonflikt maskiert werden.');
}

echo "Retention restore revalidation repository contract passed.\n";
