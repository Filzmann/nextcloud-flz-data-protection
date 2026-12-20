    <?php if ($showSettings || $showReview): ?>
        <div class="data-protection-tablist flz-tabs" role="tablist" aria-label="Bereiche des Datenschutz-Centers">
            <?php if ($cockpit !== null): ?><button id="data-protection-overview-tab" class="data-protection-tab" type="button" role="tab" aria-controls="data-protection-overview-panel" aria-selected="<?php p($defaultTab === 'overview' ? 'true' : 'false'); ?>" tabindex="<?php p($defaultTab === 'overview' ? '0' : '-1'); ?>">Übersicht</button><?php endif; ?>
            <?php if ($showReview): ?><button id="data-protection-review-tab" class="data-protection-tab" type="button" role="tab" aria-controls="data-protection-review-panel" aria-selected="<?php p($defaultTab === 'review' ? 'true' : 'false'); ?>" tabindex="<?php p($defaultTab === 'review' ? '0' : '-1'); ?>">REVIEW</button><?php endif; ?>
            <?php if ($showSettings): ?><button id="data-protection-settings-tab" class="data-protection-tab" type="button" role="tab" aria-controls="data-protection-settings-panel" aria-selected="<?php p($defaultTab === 'settings' ? 'true' : 'false'); ?>" tabindex="<?php p($defaultTab === 'settings' ? '0' : '-1'); ?>">Einstellungen</button><?php endif; ?>
        </div>
    <?php else: ?>
        <section class="data-protection-report data-protection-empty-state flz-box" aria-labelledby="data-protection-no-app-access-heading">
            <h2 id="data-protection-no-app-access-heading">Kein fachlicher Bereich verfügbar</h2>
            <p>Dieser App-Einstieg enthält ausschließlich geschützte Datenschutz- und Betriebsfunktionen. Die persönliche Art.-15-Auskunft befindet sich in den persönlichen Nextcloud-Einstellungen unter „Datenschutz“.</p>
        </section>
    <?php endif; ?>

