<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * DP-09: Additive, idempotente Ablage für den revisionsgesicherten Nachweis der
 * Post-Restore-Revalidierung. Bestehende Tabellen und Daten bleiben unangetastet;
 * bei einem Upgrade mit vorhandener Tabelle ist der Schritt ein No-Op.
 */
final class Version000008Date20261219001 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if ($schema->hasTable('flz_dp_retention_restore')) {
            return null;
        }
        $table = $schema->createTable('flz_dp_retention_restore');
        $table->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true]);
        $table->addColumn('revision', 'integer', ['notnull' => true]);
        $table->addColumn('result', 'string', ['length' => 16, 'notnull' => true]);
        // JSON-Spalten als Text: String ist auf 4.000 Zeichen begrenzt und
        // JSON-Nutzlasten (checks/expired_candidates/held_candidates) liegen darüber.
        $table->addColumn('checks', 'text', ['notnull' => true]);
        $table->addColumn('blockers', 'text', ['notnull' => true]);
        $table->addColumn('activation_revision', 'integer', ['notnull' => true]);
        $table->addColumn('expired_candidates', 'text', ['notnull' => true]);
        $table->addColumn('held_candidates', 'text', ['notnull' => true]);
        $table->addColumn('violations', 'text', ['notnull' => true]);
        $table->addColumn('evaluated_at', 'datetime_immutable', ['notnull' => true]);
        $table->addColumn('validated_by', 'string', ['length' => 64, 'notnull' => true]);
        $table->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['revision'], 'flz_dp_ret_restore_revision');
        $table->addIndex(['created_at'], 'flz_dp_ret_restore_created');
        return $schema;
    }
}
