<?php

declare(strict_types=1);

/** @var array $dpoSetup */
$groups = is_array($dpoSetup['groups'] ?? null) ? $dpoSetup['groups'] : [];
$pinned = is_string($dpoSetup['pinned_group'] ?? null) ? $dpoSetup['pinned_group'] : '';
$canonical = is_string($dpoSetup['canonical_group'] ?? null) ? $dpoSetup['canonical_group'] : 'Datenschutzbeauftragte';
$canonicalExists = (bool)($dpoSetup['canonical_exists'] ?? false);
$done = (bool)($dpoSetup['first_start_done'] ?? false);
$effective = is_string($dpoSetup['effective_group'] ?? null) ? $dpoSetup['effective_group'] : null;
?>
<section aria-labelledby="flz-data-protection-first-start-heading">
    <h1 id="flz-data-protection-first-start-heading"><?php p($l->t('Erststart: Rolle des Datenschutzbeauftragten einrichten')); ?></h1>
    <p><?php p($l->t('Beim Erststart wird die Rolle des Datenschutzbeauftragten eingerichtet, sofern keine vergleichbare Rolle gewählt wurde. Wählen Sie eine vorhandene Gruppe oder legen Sie die kanonische Gruppe neu an.')); ?></p>
    <p role="status"><?php p($l->t('Status:')); ?> <?php p($done ? $l->t('Erststart abgeschlossen') : $l->t('Erststart offen')); ?> · <?php p($l->t('Effektive DPO-Gruppe:')); ?> <strong><?php p($effective ?? '—'); ?></strong></p>

    <form id="flz-data-protection-dpo-first-start-form">
        <label for="flz-data-protection-dpo-group"><?php p($l->t('Vorhandene Gruppe als DPO-Rolle verwenden')); ?></label>
        <select id="flz-data-protection-dpo-group" name="dpo_group">
            <option value="">—</option>
            <?php foreach ($groups as $gid): ?>
                <option value="<?php p((string)$gid); ?>"<?php if ($gid === $pinned) echo ' selected'; ?>><?php p((string)$gid); ?></option>
            <?php endforeach; ?>
        </select>
        <div>
            <button type="submit" data-dpo-mode="select"><?php p($l->t('Ausgewählte Gruppe verwenden')); ?></button>
            <button type="submit" data-dpo-mode="spawn"<?php if ($canonicalExists) echo ' disabled'; ?>><?php p($l->t('Datenschutzbeauftragte neu anlegen')); ?></button>
            <button type="submit" data-dpo-mode="defer"><?php p($l->t('Später einrichten')); ?></button>
        </div>
        <p id="flz-data-protection-first-start-status" role="status" aria-live="polite"></p>
    </form>
    <p><small><?php p($l->t('Kanonische Gruppe:')); ?> <?php p($canonical); ?></small></p>
</section>
