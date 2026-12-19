<div class="orgsuite-host" data-orgsuite data-suite="ds" data-current-app="flz_data_protection"></div>
    <header class="data-protection-header">
        <div>
            <p class="data-protection-kicker">IKT und Datenschutz</p>
            <div class="data-protection-title-row"><h1 id="data-protection-heading">Datenschutz-Center</h1><?php if ($_['showMissingAdminGrant'] ?? false): ?><button type="button" id="data-protection-admin-grant-warning" class="flz-shared-warn-trigger" aria-haspopup="dialog" aria-expanded="false" aria-controls="data-protection-admin-access-overlay" aria-label="Fehlender fachlicher Admin-Vollzugriff: Freigabesteuerung im Overlay öffnen"><span aria-hidden="true">⚠</span></button><?php endif; ?></div>
        </div>
    </header>

    <?php if ($_['showMissingAdminGrant'] ?? false): ?>
        <section hidden class="data-protection-report data-protection-warning flz-box" aria-labelledby="data-protection-admin-access-required-heading">
            <h2 id="data-protection-admin-access-required-heading">Kein fachlicher Admin-Vollzugriff</h2>
            <p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Für den geschützten REVIEW-Bereich fehlt eine aktive app-lokale Freigabe.</p>
            <?php if ($_['showAdminAccessLink'] ?? false): ?>
                <p><button type="button" data-open-admin-access>Zur app-lokalen Freigabesteuerung</button></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

