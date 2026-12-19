    <?php if (($_['showMissingAdminGrant'] ?? false) || ($_['canManageAdminAccess'] ?? false) || ($_['canReadAdminAccessHistory'] ?? false)): ?>
    <div id="data-protection-admin-access-overlay" class="flz-shared-overlay" hidden>
        <div class="flz-shared-overlay__panel" role="dialog" aria-modal="true" aria-labelledby="data-protection-admin-access-overlay-title">
            <div class="flz-shared-overlay__head">
                <h2 id="data-protection-admin-access-overlay-title">Zeitlich begrenzter Admin-Vollzugriff</h2>
                <button type="button" id="data-protection-admin-access-overlay-close" aria-label="Schließen" title="Schließen">×</button>
            </div>
            <div class="flz-shared-overlay__content">
                <?php if ($_['showMissingAdminGrant'] ?? false): ?>
                    <div class="flz-shared-overlay__warning">
                        <p><strong>Kein fachlicher Admin-Vollzugriff.</strong></p>
                        <p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Es fehlt eine aktive app-lokale Freigabe.</p>
                        <p>Freigaben dürfen nur ausdrücklich berechtigte Datenschutzrollen erteilen oder widerrufen, höchstens für 24 Stunden.</p>
                    </div>
                <?php endif; ?>
                <?php if (($_['canManageAdminAccess'] ?? false) || ($_['canReadAdminAccessHistory'] ?? false)): ?>
                    <section id="data-protection-full-access" class="data-protection-report data-protection-area-card" aria-labelledby="data-protection-full-access-heading" data-can-manage="<?php p(($_['canManageAdminAccess'] ?? false) ? 'true' : 'false'); ?>">
                        <h3 id="data-protection-full-access-heading">Freigabesteuerung</h3>
                        <p>Das Verwaltungsrecht und das Leserecht für die Historie werden getrennt und serverseitig geprüft.</p>
                        <?php if ($_['canManageAdminAccess'] ?? false): ?>
                        <form id="data-protection-full-access-form">
                            <label>Admin-Benutzerkennung <input name="targetUid" required maxlength="64" autocomplete="off"></label>
                            <label>Dauer
                                <select name="durationMinutes" required>
                                    <option value="60">1 Stunde</option>
                                    <option value="240">4 Stunden</option>
                                    <option value="480">8 Stunden</option>
                                    <option value="1440">24 Stunden</option>
                                </select>
                            </label>
                            <label><input id="data-protection-full-access-enabled" name="enabled" type="checkbox" required> Vollzugriff für diesen Zeitraum aktivieren</label>
                            <button type="submit">Freigabe aktivieren</button>
                        </form>
                        <?php endif; ?>
                        <?php if ($_['canReadAdminAccessHistory'] ?? false): ?>
                        <div class="data-protection-table-wrapper">
                            <table class="data-protection-table">
                                <caption>Protokollierte Admin-Vollzugriffszeiträume</caption>
                                <thead><tr><th>Ziel-Admin</th><th>Freigegeben von</th><th>Von</th><th>Geplant bis</th><th>Tatsächlich bis / Status</th><th>Aktion</th></tr></thead>
                                <tbody id="data-protection-full-access-history"><tr><td colspan="6">Freigaben werden geladen.</td></tr></tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                        <p id="data-protection-full-access-status" role="status" aria-live="polite"></p>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
