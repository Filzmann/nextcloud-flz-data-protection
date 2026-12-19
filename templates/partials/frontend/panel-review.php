    <?php if ($showReview): ?>
        <section id="data-protection-review-panel" class="data-protection-area" role="tabpanel" aria-labelledby="data-protection-review-tab" <?php if ($defaultTab !== 'review'): ?>hidden<?php endif; ?>>
            <h2>Datenschutz-REVIEW</h2>
            <div class="data-protection-area-grid">
                <section id="data-protection-retention" class="data-protection-report data-protection-area-card flz-box" aria-labelledby="data-protection-retention-heading">
                    <h3 id="data-protection-retention-heading">Datenschutz-REVIEW-Kandidaten</h3>
                    <p>Die Vorschau wird aus den Fachapps abgerufen. Sie löst keine Löschung oder Anonymisierung aus.</p>
                    <div id="data-protection-retention-results" aria-live="polite">
                        <p role="status">REVIEW-Kandidaten werden geladen.</p>
                    </div>
                </section>
            </div>
        </section>
    <?php endif; ?>

