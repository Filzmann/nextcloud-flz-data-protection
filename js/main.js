const translate = (typeof window !== 'undefined' && typeof window.t === 'function') ? window.t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)
const loadRetentionReview = async (continuation = null, button = null) => {
    const results = document.getElementById('data-protection-retention-results');
    if (!results) return;
    if (button) button.disabled = true;
    try {
        const path = continuation === null
            ? '/apps/flz_data_protection/api/v1/retention-review'
            : `/apps/flz_data_protection/api/v1/retention-review?continuation=${encodeURIComponent(continuation)}`;
        const response = await fetch(OC.generateUrl(path), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', requesttoken: OC.requestToken },
        });
        const report = await response.json();
        if (!response.ok) throw new Error(translate('flz_data_protection', 'Retention-Prüfung ist nicht verfügbar.'));
        const continueReview = (token, sourceButton) => loadRetentionReview(token, sourceButton);
        if (continuation === null) {
            window.FlzDataProtection.retentionView.render(results, report, continueReview);
        } else {
            window.FlzDataProtection.retentionView.append(results, report, continueReview);
        }
    } catch (error) {
        const message = document.createElement('p');
        message.setAttribute('role', 'alert');
        message.textContent = translate('flz_data_protection', 'Die REVIEW-Vorschau konnte nicht geladen werden.');
        if (continuation === null) results.replaceChildren(message);
        else results.append(message);
        if (button) button.disabled = false;
    }
};

// Tablist-Logik (Klick, ArrowLeft/ArrowRight/Home/End, aria-selected/tabindex-Roving,
// Panel-Umschaltung ueber aria-controls) kommt aus dem app-lokalen
// flz_shared-Browser-Bundle (shared/tabs, im Template vor diesem Modul geladen).
// Die serverseitig gerenderte Initialwahl (aria-selected/tabindex/panel hidden)
// bleibt erhalten, weil shared.ui.Tabs nur bei fehlendem aria-selected="true"
// selbst aktiviert.
const initializeTabs = () => {
    const shared = (typeof window !== 'undefined' && window.OCA && window.OCA.FlzDataProtection && window.OCA.FlzDataProtection.Shared) || null;
    if (!shared || !shared.ui || typeof shared.ui.Tabs !== 'function') return;
    new shared.ui.Tabs({ root: document, tablistSelector: '.data-protection-tablist' });
};

document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('data-protection-app');
    if (root) {
        initializeTabs();
        // Cockpit-Kacheln springen in den jeweiligen Tab.
        root.addEventListener('click', (event) => {
            const trigger = event.target instanceof Element ? event.target.closest('[data-goto-tab]') : null;
            if (!trigger) return;
            const tab = document.getElementById(`data-protection-${trigger.getAttribute('data-goto-tab')}-tab`);
            if (tab) tab.click();
        });
        loadRetentionReview();
        root.dataset.ready = 'true';
    }
});
