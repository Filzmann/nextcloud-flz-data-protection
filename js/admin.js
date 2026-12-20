(function () {
    'use strict';
    const translate = (typeof window !== 'undefined' && typeof window.t === 'function') ? window.t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    const form = document.getElementById('data-protection-permission-settings-form');
    const notice = document.getElementById('data-protection-admin-notice');
    if (form && notice) form.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const body = new URLSearchParams();
            form.querySelectorAll('select[data-permission]').forEach((select) => {
                if (select.disabled) return;
                const key = `assignments[${select.dataset.permission}][]`;
                const selected = Array.from(select.selectedOptions);
                if (selected.length === 0) body.append(key, '');
                selected.forEach((option) => body.append(key, option.value));
            });
            const response = await fetch(OC.generateUrl('/apps/flz_data_protection/api/v1/retention-settings'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { requesttoken: OC.requestToken, Accept: 'application/json' },
                body,
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || translate('flz_data_protection', 'Speichern fehlgeschlagen.'));
            notice.textContent = translate('flz_data_protection', 'Gespeichert.');
            notice.setAttribute('role', 'status');
        } catch (error) {
            notice.textContent = error.message || translate('flz_data_protection', 'Speichern fehlgeschlagen.');
            notice.setAttribute('role', 'alert');
        }
        notice.hidden = false;
    });

    // Demo-Content (DC-01): install/cleanup ausschliesslich mit ausdrücklicher Bestätigung.
    const demoConfirm = document.getElementById('flz-dp-demo-confirm');
    const demoInstall = document.getElementById('flz-dp-demo-install');
    const demoCleanupConfirm = document.getElementById('flz-dp-demo-cleanup-confirm');
    const demoCleanup = document.getElementById('flz-dp-demo-cleanup');
    const demoNotice = document.getElementById('flz-dp-demo-notice');
    if (demoConfirm && demoInstall && demoCleanupConfirm && demoCleanup && demoNotice) {
        demoConfirm.addEventListener('change', () => { demoInstall.disabled = !demoConfirm.checked; });
        demoCleanupConfirm.addEventListener('change', () => { demoCleanup.disabled = !demoCleanupConfirm.checked; });
        const post = async (path, body) => {
            const response = await fetch(OC.generateUrl('/apps/flz_data_protection' + path), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { requesttoken: OC.requestToken, 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(body),
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.error || translate('flz_data_protection', 'Aktion fehlgeschlagen.'));
            return payload;
        };
        demoInstall.addEventListener('click', async () => {
            if (!demoConfirm.checked) return;
            demoInstall.disabled = true;
            demoNotice.hidden = false;
            demoNotice.className = 'data-protection-notice';
            demoNotice.textContent = translate('flz_data_protection', 'Demo-Pack wird installiert …');
            try {
                const response = await post('/api/v1/admin/demo-pack/install', { confirmed: true });
                demoNotice.classList.add('is-success');
                demoNotice.textContent = `${response.result.groups.join(', ')} ${translate('flz_data_protection', 'mit synthetischen Demokonten angelegt.')}`;
                demoConfirm.checked = false;
            } catch (error) {
                demoNotice.classList.add('is-error');
                demoNotice.textContent = error.message || translate('flz_data_protection', 'Das Demo-Pack konnte nicht installiert werden.');
                demoInstall.disabled = false;
            }
        });
        demoCleanup.addEventListener('click', async () => {
            if (!demoCleanupConfirm.checked) return;
            demoCleanup.disabled = true;
            demoNotice.hidden = false;
            demoNotice.className = 'data-protection-notice';
            demoNotice.textContent = translate('flz_data_protection', 'Demo-Pack wird entfernt …');
            try {
                const response = await post('/api/v1/admin/demo-pack/cleanup', { confirmed: true });
                demoNotice.classList.add('is-success');
                demoNotice.textContent = `${response.result.deletedUsers} ${translate('flz_data_protection', 'Demokonten und')} ${response.result.deletedGroups} ${translate('flz_data_protection', 'Demogruppen entfernt.')}`;
                demoCleanupConfirm.checked = false;
            } catch (error) {
                demoNotice.classList.add('is-error');
                demoNotice.textContent = error.message || translate('flz_data_protection', 'Das Demo-Pack konnte nicht entfernt werden.');
                demoCleanup.disabled = false;
            }
        });
    }
})();
