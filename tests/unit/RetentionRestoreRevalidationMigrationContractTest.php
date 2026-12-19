<?php

declare(strict_types=1);

use OCA\FlzDataProtection\Migration\Version000008Date20261219001;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

$root = dirname(__DIR__, 2);
$migrationFile = $root . '/lib/Migration/Version000008Date20261219001.php';
if (!is_file($migrationFile)) {
    throw new RuntimeException('Die additive DP-09-Revalidierungs-Migration fehlt.');
}
$migration = (string)file_get_contents($migrationFile);

// Vertrags mínima: Tabelle, Spalten, eindeutige Revisions-Index, Idempotenz-Guard.
foreach ([
    'flz_dp_retention_restore', 'revision', 'result', 'checks', 'blockers',
    'activation_revision', 'expired_candidates', 'held_candidates', 'violations',
    'evaluated_at', 'validated_by', 'created_at',
    'flz_dp_ret_restore_revision', "hasTable('flz_dp_retention_restore')",
] as $contract) {
    if (!str_contains($migration, $contract)) {
        throw new RuntimeException('Revalidierungs-Migrationsvertrag fehlt: ' . $contract);
    }
}
// Additiv + idempotent: keine destruktiven Schemaänderungen, kein DML auf Bestandsdaten.
if (preg_match('/drop(Table|Column|Index)|rename(Table|Column|Index)/i', $migration) === 1) {
    throw new RuntimeException('Die Revalidierungs-Migration darf ein bestehendes Schema nicht destruktiv ändern.');
}
if (preg_match('/(insert|update|delete|executeStatement|executeQuery)\s*\(/i', $migration) === 1) {
    throw new RuntimeException('Die Revalidierungs-Migration darf keine Bestandsdaten verändern (kein DML).');
}
// Kundenlokale Rechts-/DPO-Evidenz darf nicht Teil des technischen Nachweises sein.
foreach (['legal_evidence', 'agreement', 'dpo_confirmed', 'authorization_ref'] as $forbidden) {
    if (str_contains($migration, $forbidden)) {
        throw new RuntimeException('Kundenlokale Rechts-/DPO-Evidenz ist Teil der Revalidierungs-Tabelle: ' . $forbidden);
    }
}
// Upgrade-Erkennung: App-Version muss über 0.1.5 liegen, damit die Migration auf 0.1.5-Installationen läuft.
$info = (string)file_get_contents($root . '/appinfo/info.xml');
if (preg_match('/<version>([^<]+)<\/version>/', $info, $match) !== 1 || version_compare($match[1], '0.1.5', '<=')) {
    throw new RuntimeException('Die App-Version muss für die additive Revalidierungs-Migration über 0.1.5 liegen.');
}

// Funktionale Fresh-Install- und Upgrade-Prüfung mit gefälschtem Schema.
$output = new class implements IOutput {
    public function debug(string $message): void {}
    public function info($message) {}
    public function warning($message) {}
    public function startProgress($max = 0) {}
    public function advance($step = 1, $description = '') {}
    public function finishProgress() {}
};
$makeSchema = static function (): ISchemaWrapper {
    return new class implements ISchemaWrapper {
        /** @var array<string, object> */
        public array $tables = [];
        public function hasTable(string $tableName): bool { return isset($this->tables[$tableName]); }
        public function createTable(string $tableName) {
            return $this->tables[$tableName] = new class {
                /** @var array<string, array{0:string,1:array<string,mixed>}> */
                public array $columns = [];
                /** @var array<string, array{unique:bool,cols:list<string>}> */
                public array $indexes = [];
                /** @var list<string> */
                public array $primaryKey = [];
                public function addColumn(string $name, string $type, array $options = []): void { $this->columns[$name] = [$type, $options]; }
                public function setPrimaryKey(array $columns): void { $this->primaryKey = $columns; }
                public function addUniqueIndex(array $columns, string $name): void { $this->indexes[$name] = ['unique' => true, 'cols' => $columns]; }
                public function addIndex(array $columns, string $name): void { $this->indexes[$name] = ['unique' => false, 'cols' => $columns]; }
            };
        }
    };
};

$step = new Version000008Date20261219001();

// Fresh Install auf leerem Schema: Tabelle wird vollständig angelegt.
$schema = $makeSchema();
$result = $step->changeSchema($output, static fn() => $schema, []);
if ($result === null || !$schema->hasTable('flz_dp_retention_restore')) {
    throw new RuntimeException('Fresh Install legt die Revalidierungs-Tabelle nicht an.');
}
$table = $schema->tables['flz_dp_retention_restore'];
foreach (['id', 'revision', 'result', 'checks', 'blockers', 'activation_revision', 'expired_candidates', 'held_candidates', 'violations', 'evaluated_at', 'validated_by', 'created_at'] as $column) {
    if (!isset($table->columns[$column])) {
        throw new RuntimeException('Fresh Install: Spalte fehlt: ' . $column);
    }
}
if ($table->primaryKey !== ['id']) {
    throw new RuntimeException('Fresh Install: Primärschlüssel fehlt.');
}
if (($table->indexes['flz_dp_ret_restore_revision']['unique'] ?? false) !== true
    || $table->indexes['flz_dp_ret_restore_revision']['cols'] !== ['revision']) {
    throw new RuntimeException('Fresh Install: eindeutiger Revisionsindex fehlt.');
}

// Idempotenz: erneuter Lauf auf frischem Schema mit vorhandener Tabelle ist ein No-Op.
$result2 = $step->changeSchema($output, static fn() => $schema, []);
if ($result2 !== null) {
    throw new RuntimeException('Die Migration ist nicht idempotent: zweiter Lauf änderte das Schema.');
}

// Upgrade mit synthetischen Bestandsdaten: Tabelle existiert bereits mit Zeilen —
// die Migration darf weder Schema ändern noch Daten anfassen (kein DML, No-Op-Return).
$upgradeSchema = $makeSchema();
$upgradeSchema->createTable('flz_dp_retention_restore'); // simuliert vorhandene Tabelle inkl. Bestandsdaten
$existingTables = count($upgradeSchema->tables);
$upgradeResult = $step->changeSchema($output, static fn() => $upgradeSchema, []);
if ($upgradeResult !== null || count($upgradeSchema->tables) !== $existingTables) {
    throw new RuntimeException('Upgrade mit Bestandsdaten darf kein Schema ändern.');
}

echo "Retention restore revalidation migration contract passed.\n";
