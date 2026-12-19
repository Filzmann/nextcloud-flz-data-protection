    <?php if ($cockpit !== null): ?>
        <section id="data-protection-overview-panel" class="data-protection-area" role="tabpanel" aria-labelledby="data-protection-overview-tab" <?php if ($defaultTab !== 'overview'): ?>hidden<?php endif; ?>>
            <h2>Übersicht</h2>
            <p>Alle Datenschutz-Bereiche dieser App an einer Stelle. Die persönliche Auskunft nach Art. 15 DSGVO bleibt im normalen Nextcloud-Menü unter „Persönliche Einstellungen“ → „Datenschutz“.</p>
            <div class="data-protection-area-grid">
                <section class="data-protection-report data-protection-area-card flz-box" aria-labelledby="data-protection-cockpit-selfservice-heading">
                    <h3 id="data-protection-cockpit-selfservice-heading">Persönliche Art.-15-Auskunft</h3>
                    <p>Gesammelte Selbstauskunft für das eigene Konto, bereitgestellt von allen registrierten Apps.</p>
                    <p><a class="button" href="<?php p($cockpit['selfServiceUrl'] ?? '#'); ?>">Zur persönlichen Auskunft (Einstellungen → Datenschutz)</a></p>
                </section>
                <section class="data-protection-report data-protection-area-card flz-box" aria-labelledby="data-protection-cockpit-providers-heading">
                    <h3 id="data-protection-cockpit-providers-heading">Provider-Abdeckung</h3>
                    <p><?php p((string)($cockpit['providersRegistered'] ?? 0)); ?> personenbezogene Provider, <?php p((string)($cockpit['retentionProvidersRegistered'] ?? 0)); ?> Retention-Provider registriert. Fehlende Provider bleiben in der jeweiligen Auskunft sichtbar.</p>
                </section>
                <?php if ($showReview): ?>
                <section class="data-protection-report data-protection-area-card flz-box" aria-labelledby="data-protection-cockpit-review-heading">
                    <h3 id="data-protection-cockpit-review-heading">Retention-REVIEW</h3>
                    <p><?php p(($cockpit['openReviewCandidates'] ?? null) === null ? 'Status wird geladen.' : ((string)($cockpit['openReviewCandidates'])) . ' offene Prüfkandidaten.'); ?></p>
                    <p><button type="button" data-goto-tab="review">Zum REVIEW-Bereich</button></p>
                </section>
                <?php endif; ?>
                <section class="data-protection-report data-protection-area-card flz-box" aria-labelledby="data-protection-cockpit-grants-heading">
                    <h3 id="data-protection-cockpit-grants-heading">Admin-Freigaben</h3>
                    <p><?php p((string)($cockpit['activeAdminGrants'] ?? 0)); ?> aktive zeitlich begrenzte Admin-Freigaben (max. 24 Stunden).</p>
                    <?php if (($_['canManageAdminAccess'] ?? false) || ($_['canReadAdminAccessHistory'] ?? false)): ?><p><button type="button" data-open-admin-access>Freigabesteuerung öffnen</button></p><?php endif; ?>
                </section>
                <?php if (($_['showMissingAdminGrant'] ?? false) || ($_['retentionExecutionProfileSetupRequired'] ?? false)): ?>
                <section class="data-protection-report data-protection-area-card data-protection-warning flz-box" aria-labelledby="data-protection-cockpit-warnings-heading">
                    <h3 id="data-protection-cockpit-warnings-heading">Hinweise</h3>
                    <?php if ($_['showMissingAdminGrant'] ?? false): ?><p>Diesem Administrationskonto fehlt ein aktiver fachlicher Admin-Vollzugriff.</p><?php endif; ?>
                    <?php if ($_['retentionExecutionProfileSetupRequired'] ?? false): ?><p>Das optionale lokale Rechtsprofil ist noch nicht eingerichtet.</p><?php endif; ?>
                </section>
                <?php endif; ?>
                <?php if ($showSettings): ?>
                <section class="data-protection-report data-protection-area-card flz-box" aria-labelledby="data-protection-cockpit-settings-heading">
                    <h3 id="data-protection-cockpit-settings-heading">Fachliche Einstellungen</h3>
                    <p>Rechtematrix, Aufbewahrungsprüfung, Rechtsprofil und Risikobereiche.</p>
                    <p><button type="button" data-goto-tab="settings">Zu den Einstellungen</button></p>
                </section>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

