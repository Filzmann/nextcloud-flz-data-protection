<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$technicalAdminTemplate = (string)file_get_contents($root . '/templates/admin.php');
$template = (string)fldp_template_source($root);
// Das Admin-Access-Overlay wird als shared UI-Element (flz_shared) gerendert;
// die Overlay-internen Marker werden am gerenderten Partial geprueft.
require_once $root . '/vendor/flz-shared/php/vendor/autoload.php';
$_['showMissingAdminGrant'] = true;
$_['canManageAdminAccess'] = true;
$_['canReadAdminAccessHistory'] = true;
ob_start();
require $root . '/templates/partials/frontend/admin-access-overlay.php';
$overlayHtml = (string)ob_get_clean();
$script = (string)file_get_contents($root . '/js/admin-access.js');
$bundleOverlay = is_file($root . '/js/shared/overlay.js') ? (string)file_get_contents($root . '/js/shared/overlay.js') : '';
$routes = (string)file_get_contents($root . '/appinfo/routes.php');
$pageController = (string)file_get_contents($root . '/lib/Controller/PageController.php');

foreach (['data-protection-full-access-form', 'data-protection-full-access-enabled', 'data-protection-full-access-history', 'value="1440"'] as $contract) {
    if (!str_contains($overlayHtml, $contract)) throw new RuntimeException('App-lokale DPO-Freigabesteuerung fehlt: ' . $contract);
}
foreach (['/api/v1/admin/full-access', 'durationMinutes', 'targetUid'] as $contract) {
    if (!str_contains($script . $routes, $contract)) throw new RuntimeException('Vollzugriffs-UI/API-Vertrag fehlt: ' . $contract);
}
if (!str_contains($routes, "'verb' => 'DELETE'")) throw new RuntimeException('Widerrufroute fehlt.');
if (str_contains($template . $script, 'allow_nextcloud_admin_review')) throw new RuntimeException('Unbefristeter nativer Adminzugriff ist noch aktivierbar.');
if (str_contains($technicalAdminTemplate, 'data-protection-full-access-form')) throw new RuntimeException('Freigabesteuerung ist noch an den technischen Adminbereich gebunden.');
foreach (['canManageAdminAccess', 'showMissingAdminGrant', 'showAdminAccessLink'] as $contract) {
    if (!str_contains($template, $contract)) throw new RuntimeException('Rollenabhängige Eintritts- und UI-Grenze fehlt: ' . $contract);
    if (!str_contains($pageController, "'" . $contract . "'")) throw new RuntimeException('PageController liefert die Eintritts- und UI-Grenze nicht: ' . $contract);
}
if (!str_contains($overlayHtml, 'Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff')) throw new RuntimeException('Sichere Eintrittsmeldung fehlt.');

// Overlay-Vertrag: Das Warn-Icon am App-Titel ist ein Button, der ein modales Overlay öffnet.
// Overlay-Shell und -Inhalt stammen aus dem gerenderten shared Partial, der Warn-Trigger aus dem Header.
$overlayId = 'data-protection-admin-access-overlay';
foreach ([
    'id="' . $overlayId . '"',
    'class="flz-shared-overlay"',
    'role="dialog"',
    'aria-modal="true"',
    'data-protection-admin-access-overlay-close',
] as $contract) {
    if (!str_contains($overlayHtml, $contract)) throw new RuntimeException('Overlay-Vertrag fehlt im gerenderten Partial: ' . $contract);
}
foreach ([
    'id="data-protection-admin-grant-warning"',
    'aria-haspopup="dialog"',
    'aria-controls="' . $overlayId . '"',
    'aria-expanded',
] as $contract) {
    if (!str_contains($template, $contract)) throw new RuntimeException('Overlay-Vertrag fehlt in der Vorlage: ' . $contract);
}
if (str_contains($template . $overlayHtml, '<details class="data-protection-admin-grant-warning"')) throw new RuntimeException('Warn-Icon ist noch als aufklappbares details-Element umgesetzt.');
if (str_contains($template . $overlayHtml, 'href="#data-protection-full-access"')) throw new RuntimeException('Veralteter Anchor-Verweis auf die Freigabesteuerung ist noch vorhanden.');
$overlayPos = strpos($overlayHtml, 'id="' . $overlayId . '"');
$sectionPos = strpos($overlayHtml, 'data-protection-full-access-form');
$warningPos = strpos($overlayHtml, 'Kein fachlicher Admin-Vollzugriff.');
if ($overlayPos === false || $sectionPos === false || $warningPos === false || $overlayPos >= $sectionPos || $overlayPos >= $warningPos) throw new RuntimeException('Warnung und Freigabesteuerung liegen nicht innerhalb des Overlays.');
if (!str_contains($script, $overlayId) || !str_contains($script, 'AdminAccessOverlay')) throw new RuntimeException('Overlay-Steuerung fehlt im JS: ' . $overlayId);
foreach (['AdminAccessOverlay', 'Overlay', 'Escape', 'aria-expanded', 'data-open-admin-access', 'flz-shared-overlay', 'flz-shared-warn-trigger', 'Widerrufen', 'hidden'] as $contract) {
    if (!str_contains($bundleOverlay, $contract)) throw new RuntimeException('Geteiltes Overlay-Bundle fehlt: ' . $contract);
}
foreach (["'shared/overlay'", 'class="flz-shared-warn-trigger"'] as $contract) {
    if (!str_contains($template, $contract)) throw new RuntimeException('Overlay-Vertrag fehlt in der Vorlage: ' . $contract);
}
if (!str_contains($overlayHtml, 'class="flz-shared-overlay"')) throw new RuntimeException('Overlay-Vertrag fehlt im gerenderten Partial: class="flz-shared-overlay"');

echo "Data Protection admin full access overlay contract passed.\n";
