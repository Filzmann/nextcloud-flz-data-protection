#!/usr/bin/env bash
set -euo pipefail

# Isolierter Runtime-Smoke für Retention-V2 (DP-09) gegen die echte
# Datenbank (MariaDB) der dokumentierten DDEV-Instanz. Nur aus dem
# nextcloud-dev-Root ausführen. Synthetische Daten, am Ende aufgeräumt.

if [[ ! -f .ddev/config.yaml || ${PWD##*/} != nextcloud-dev ]]; then
    printf '%s\n' 'Run this smoke from the documented nextcloud-dev root.' >&2
    exit 2
fi

ddev exec --raw -d /var/www/html/html php custom_apps/flz_data_protection/tests/retention-v2-ddev-smoke.php /var/www/html/html
