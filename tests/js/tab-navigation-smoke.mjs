import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const tabsSourcePath = `${root}/js/shared/tabs.js`;
const sourcePath = `${root}/js/main.js`;
const tabsSource = readFileSync(tabsSourcePath, 'utf8');
const source = readFileSync(sourcePath, 'utf8');
const domListeners = {};
const makeTab = (id, panelId, selected) => {
    const listeners = {};
    return {
        id,
        dataset: {},
        attributes: { 'aria-controls': panelId, 'aria-selected': selected ? 'true' : 'false', tabindex: selected ? '0' : '-1' },
        addEventListener(name, callback) { listeners[name] = callback; },
        getAttribute(name) { return this.attributes[name] ?? null; },
        setAttribute(name, value) { this.attributes[name] = String(value); },
        focus() { this.focused = true; },
        listeners,
    };
};
// Serverseitig gerenderte Initialwahl: REVIEW-Tab ist vorausgewählt.
const reviewTab = makeTab('data-protection-review-tab', 'data-protection-review-panel', true);
const settingsTab = makeTab('data-protection-settings-tab', 'data-protection-settings-panel', false);
const panels = {
    'data-protection-review-panel': { hidden: false },
    'data-protection-settings-panel': { hidden: true },
};
const appRoot = { dataset: {}, addEventListener() {} };
const document = {
    addEventListener(name, callback) { domListeners[name] = callback; },
    querySelectorAll(selector) { return selector === '.data-protection-tablist [role="tab"]' ? [reviewTab, settingsTab] : []; },
    getElementById(id) {
        if (id === 'data-protection-app') return appRoot;
        if (id === 'data-protection-retention-results') return null;
        return panels[id] ?? null;
    },
};
const window = {};

vm.runInNewContext(tabsSource, { document, window, encodeURIComponent, Error }, { filename: tabsSourcePath });
vm.runInNewContext(source, { document, window, encodeURIComponent, Error, OC: { generateUrl: (p) => p, requestToken: 't' } }, { filename: sourcePath });
domListeners.DOMContentLoaded();

if (typeof window.OCA?.FlzDataProtection?.Shared?.ui?.Tabs !== 'function') {
    throw new Error('shared.ui.Tabs (Browser-Bundle 0.5.0) ist nicht verfügbar.');
}
if (reviewTab.dataset.flzSharedTabsBound !== '1' || settingsTab.dataset.flzSharedTabsBound !== '1') {
    throw new Error('Die Tablist wird nicht durch shared.ui.Tabs initialisiert.');
}
// Serverseitig gerenderte Initialwahl bleibt als Initialwahl erhalten.
if (reviewTab.getAttribute('aria-selected') !== 'true' || reviewTab.getAttribute('tabindex') !== '0' || panels['data-protection-review-panel'].hidden) {
    throw new Error('Die serverseitig gerenderte Initialwahl (aria-selected/tabindex/panel hidden) bleibt nicht erhalten.');
}
if (settingsTab.getAttribute('aria-selected') !== 'false' || settingsTab.getAttribute('tabindex') !== '-1' || !panels['data-protection-settings-panel'].hidden) {
    throw new Error('Panel und aria-selected des serverseitig nicht gewählten Tabs sind verändert.');
}

settingsTab.listeners.click();
if (settingsTab.getAttribute('aria-selected') !== 'true' || settingsTab.getAttribute('tabindex') !== '0' || panels['data-protection-settings-panel'].hidden) {
    throw new Error('Der Einstellungstab wird nicht vollständig aktiviert.');
}
if (reviewTab.getAttribute('aria-selected') !== 'false' || reviewTab.getAttribute('tabindex') !== '-1' || !panels['data-protection-review-panel'].hidden) {
    throw new Error('Das zuvor aktive Panel bleibt nach Tabwechsel sichtbar oder fokussierbar.');
}

settingsTab.listeners.keydown({ key: 'ArrowLeft', preventDefault() {} });
if (!reviewTab.focused || reviewTab.getAttribute('aria-selected') !== 'true' || reviewTab.getAttribute('tabindex') !== '0' || panels['data-protection-review-panel'].hidden) {
    throw new Error('Die Tabs sind nicht vollständig per Pfeiltaste bedienbar.');
}
if (settingsTab.getAttribute('aria-selected') !== 'false' || !panels['data-protection-settings-panel'].hidden) {
    throw new Error('Nach ArrowLeft bleibt der alte Tab aktiv oder sein Panel sichtbar.');
}

reviewTab.listeners.keydown({ key: 'ArrowRight', preventDefault() {} });
if (!settingsTab.focused || settingsTab.getAttribute('aria-selected') !== 'true' || panels['data-protection-settings-panel'].hidden) {
    throw new Error('ArrowRight aktiviert nicht den nächsten Tab.');
}

settingsTab.listeners.keydown({ key: 'Home', preventDefault() {} });
if (!reviewTab.focused || reviewTab.getAttribute('aria-selected') !== 'true') {
    throw new Error('Home aktiviert nicht den ersten Tab.');
}

reviewTab.listeners.keydown({ key: 'End', preventDefault() {} });
if (!settingsTab.focused || settingsTab.getAttribute('aria-selected') !== 'true' || !panels['data-protection-review-panel'].hidden) {
    throw new Error('End aktiviert nicht den letzten Tab.');
}

console.log('Tab navigation UI smoke passed (shared.ui.Tabs, Browser-Paket 0.5.0).');
