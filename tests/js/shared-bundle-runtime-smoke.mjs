import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const rootPath = fileURLToPath(new URL('../..', import.meta.url));
const bundlePath = `${rootPath}/js/shared`;

// Bundle-Vertrag: app-lokales Kategorie-A-Browser-Bundle, feste Dateiliste.
// Kanonische Quelle fuer Version und Digest des Browser-Pakets ist der gebündelte Vendor-Lock.
const lock = JSON.parse(readFileSync(`${bundlePath}/flz-shared.lock.json`, 'utf8'));
const vendorLock = JSON.parse(readFileSync(`${rootPath}/vendor/flz-shared/flz-shared.lock.json`, 'utf8'));
const browserLock = vendorLock.packages.browser;
assert.equal(lock.schema, 1);
assert.equal(lock.component, 'browser');
assert.equal(lock.app_id, 'flz_data_protection');
assert.equal(lock.app_namespace, 'FlzDataProtection');
assert.equal(lock.browser_global, 'window.OCA.FlzDataProtection.Shared');
assert.deepEqual(Object.keys(lock.packages), ['browser']);
assert.equal(lock.packages.browser.name, '@filzmann/shared-browser');
assert.equal(lock.packages.browser.name, browserLock.name);
assert.equal(lock.packages.browser.version, browserLock.version);
assert.match(lock.packages.browser.sha256, /^[a-f0-9]{64}$/);
assert.equal(lock.packages.browser.sha256, browserLock.sha256);
assert.deepEqual(
    readdirSync(bundlePath).sort(),
    ['LICENSE', 'api-client.js', 'app-shell.js', 'components.js', 'flz-shared.lock.json', 'l10n.js', 'model.js', 'overlay.js', 'pdfjs-loader.js', 'repository.js', 'tabs.js', 'ui.js'],
    'Die Dateiliste des Browser-Bundles weicht vom gebündelten Vendor-Lock ab.',
);

const context = {
    window: {},
    document: {
        documentElement: { dataset: {}, lang: '' },
        getElementById(id) {
            if (id === 'smoke-notice') return this._notice ?? null;
            return this.head.children.find((child) => child.id === id) ?? null;
        },
        createElement: () => ({ id: '', textContent: '', children: [], append(child) { this.children.push(child); } }),
        querySelectorAll: () => [],
        addEventListener: () => {},
        head: { children: [], appendChild(child) { this.children.push(child); } },
    },
    OC: { generateUrl: (path) => `/index.php${path}`, requestToken: 'smoke-token' },
    encodeURIComponent, JSON, String, Intl, Date, Number, Promise, Error,
};

for (const file of ['api-client.js', 'app-shell.js', 'components.js', 'model.js', 'repository.js', 'ui.js', 'overlay.js', 'l10n.js', 'pdfjs-loader.js', 'tabs.js']) {
    const path = `${bundlePath}/${file}`;
    vm.runInNewContext(readFileSync(path, 'utf8'), context, { filename: path });
}

const shared = context.window.OCA?.FlzDataProtection?.Shared;
assert.ok(shared?.api?.ApiClient, 'ApiClient fehlt im Bundle.');
assert.ok(shared?.models?.Model, 'Model fehlt im Bundle.');
assert.ok(shared?.repositories?.Repository, 'Repository fehlt im Bundle.');
assert.ok(shared?.ui?.Notice, 'Notice fehlt im Bundle.');
assert.ok(shared?.ui?.Overlay && shared?.ui?.AdminAccessOverlay, 'Overlay-Primitives fehlen im Bundle.');
assert.equal(typeof shared?.ui?.Tabs, 'function', 'shared.ui.Tabs (tabs.js, Paket 0.6.0) fehlt im Bundle.');
assert.ok(shared?.appShell?.css?.includes('.flz-app-shell') && shared.appShell.css.includes('.flz-tabs'), 'appShell-Basis-CSS fehlt im Browser-Bundle.');
shared.appShell.inject();
shared.appShell.inject();
assert.strictEqual(context.document.head.children.filter((child) => child.id === 'flz-shared-app-shell-styles').length, 1, 'App-Shell-Styles werden genau einmal injiziert.');
for (const token of ['.flz-table-wrap', '.flz-table', '.flz-details', '.flz-buttonset', '.flz-box']) {
    assert.ok(shared?.components?.css?.includes(token), `components-Basis-CSS fehlt im Browser-Bundle: ${token}`);
}
shared.components.inject();
shared.components.inject();
assert.strictEqual(context.document.head.children.filter((child) => child.id === 'flz-shared-components-styles').length, 1, 'Komponenten-Styles werden genau einmal injiziert.');
assert.ok(shared?.l10n?.t, 'l10n fehlt im Bundle.');
assert.ok(!('LocalBase' in context.window), 'Das Bundle erzeugt weiterhin window.LocalBase.');

const requests = [];
context.window.fetch = async (url, options = {}) => {
    requests.push([url, options]);
    return { ok: true, status: 200, text: async () => JSON.stringify({ ok: true }) };
};
const client = new shared.api.ApiClient({ appId: 'flz_data_protection' });
await client.request('/api/state');
assert.strictEqual(requests[0][0], '/index.php/apps/flz_data_protection/api/state');
assert.strictEqual(requests[0][1].headers.requesttoken, 'smoke-token');

class Entry extends shared.models.Model {
    constructor(data) { super(); this.data = data; }
    toArray() { return { ...this.data }; }
}
assert.strictEqual(JSON.stringify(Entry.get({ id: 1 }).to_array()), JSON.stringify({ id: 1 }));
assert.strictEqual(Entry.get_all([{ id: 1 }, null, { id: 2 }]).length, 2);
assert.strictEqual(Entry.get(null), null);
assert.throws(() => Entry.get({}).save(), /gespeichert/);

const repoCalls = [];
const repo = new shared.repositories.Repository({
    request: async (path, options = {}) => { repoCalls.push([path, options]); return { ok: true }; },
});
await repo.request('/api/x');
await repo.post('/api/y', { a: 1 });
assert.strictEqual(repo.encode('a b'), 'a%20b');
assert.strictEqual(JSON.stringify(repoCalls), JSON.stringify([
    ['/api/x', {}],
    ['/api/y', { method: 'POST', body: JSON.stringify({ a: 1 }) }],
]));

const noticeElement = { className: '', hidden: true, textContent: '' };
context.document._notice = noticeElement;
const notice = new shared.ui.Notice('smoke-notice', { baseClass: 'smoke-notice', typeClassPrefix: 'smoke-notice--' });
notice.success('Bereit');
assert.strictEqual(noticeElement.textContent, 'Bereit');
assert.strictEqual(noticeElement.hidden, false);
assert.strictEqual(noticeElement.className, 'smoke-notice smoke-notice--success');
notice.clear();
assert.strictEqual(noticeElement.hidden, true);

shared.ui.injectOverlayStyles();
shared.ui.injectOverlayStyles();
assert.strictEqual(context.document.head.children.filter((child) => child.id === 'flz-shared-overlay-styles').length, 1, 'Overlay-Styles werden genau einmal injiziert.');

console.log(`Data Protection shared bundle runtime smoke passed (Browser-Paket ${browserLock.version} inkl. tabs.js und components.js).`);
