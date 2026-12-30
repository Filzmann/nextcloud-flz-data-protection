(function () {
    'use strict';

    const translate = (typeof window !== 'undefined' && typeof window.t === 'function')
        ? window.t
        : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text);

    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById('flz-data-protection-dpo-first-start-form');
        const status = document.getElementById('flz-data-protection-first-start-status');
        if (!form) return;

        let mode = 'select';
        form.querySelectorAll('button[data-dpo-mode]').forEach((button) => {
            button.addEventListener('click', () => {
                mode = button.dataset.dpoMode || 'select';
            });
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const body = new URLSearchParams();
            body.append('mode', mode);
            if (mode === 'select') {
                const select = form.querySelector('#flz-data-protection-dpo-group');
                body.append('group_id', select ? select.value : '');
            }
            if (status) status.textContent = translate('flz_data_protection', 'DPO-Rolle wird gespeichert …');
            try {
                const response = await fetch(OC.generateUrl('/apps/flz_data_protection/api/v1/dpo-first-start'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'requesttoken': OC.requestToken
                    },
                    body
                });
                const data = await response.json();
                if (!response.ok || data.ok === false) {
                    throw new Error((data && data.message) || translate('flz_data_protection', 'DPO-Rolle konnte nicht gespeichert werden.'));
                }
                window.location.href = OC.generateUrl('/apps/flz_data_protection/');
            } catch (error) {
                if (status) status.textContent = error instanceof Error ? error.message : translate('flz_data_protection', 'DPO-Rolle konnte nicht gespeichert werden.');
            }
        });
    });
})();
