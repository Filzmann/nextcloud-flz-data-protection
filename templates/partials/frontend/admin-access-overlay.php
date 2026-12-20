<?php
// Admin-Access-Overlay als shared UI-Element (flz_shared php-runtime, ADR 0004).
// Texte, IDs und Klassen bleiben app-spezifisch und werden hier als Config uebergeben.
if (($_['showMissingAdminGrant'] ?? false) || ($_['canManageAdminAccess'] ?? false) || ($_['canReadAdminAccessHistory'] ?? false)): ?>
<?php
echo \OCA\FlzDataProtection\Vendor\Filzmann\Shared\Ui\AdminAccessOverlay::render([
    'id_prefix' => 'data-protection',
    'title' => 'Zeitlich begrenzter Admin-Vollzugriff',
    'close_label' => 'Schließen',
    'warning_html' => '<p><strong>Kein fachlicher Admin-Vollzugriff.</strong></p><p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Es fehlt eine aktive app-lokale Freigabe.</p><p>Freigaben dürfen nur ausdrücklich berechtigte Datenschutzrollen erteilen oder widerrufen, höchstens für 24 Stunden.</p>',
    'section_class' => 'data-protection-report data-protection-area-card flz-box',
    'section_extra_attrs' => ' data-can-manage="' . (($_['canManageAdminAccess'] ?? false) ? 'true' : 'false') . '"',
    'section_heading_level' => 3,
    'manage_heading' => 'Freigabesteuerung',
    'manage_text' => 'Das Verwaltungsrecht und das Leserecht für die Historie werden getrennt und serverseitig geprüft.',
    'field_uid_label' => 'Admin-Benutzerkennung',
    'field_duration_label' => 'Dauer ',
    'duration_options' => ['60' => '1 Stunde', '240' => '4 Stunden', '480' => '8 Stunden', '1440' => '24 Stunden'],
    'field_enabled_label' => 'Vollzugriff für diesen Zeitraum aktivieren',
    'submit_label' => 'Freigabe aktivieren',
    'button_class' => '',
    'table_wrap_class' => 'data-protection-table-wrapper flz-table-wrap',
    'table_class' => 'data-protection-table flz-table',
    'table_caption' => 'Protokollierte Admin-Vollzugriffszeiträume',
    'table_headers' => ['Ziel-Admin', 'Freigegeben von', 'Von', 'Geplant bis', 'Tatsächlich bis / Status', 'Aktion'],
    'table_loading' => 'Freigaben werden geladen.',
    'show_form' => (bool)($_['canManageAdminAccess'] ?? false),
    'show_history' => (bool)($_['canReadAdminAccessHistory'] ?? false),
    'status_position' => 'after_table',
], (bool)($_['showMissingAdminGrant'] ?? false), (bool)((($_['canManageAdminAccess'] ?? false) || ($_['canReadAdminAccessHistory'] ?? false))));
?>
<?php endif; ?>
