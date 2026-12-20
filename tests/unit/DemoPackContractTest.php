<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$service = file_get_contents($root . '/lib/Service/DataProtectionDemoPackService.php');
$command = file_get_contents($root . '/lib/Command/SeedDemoCommand.php');
$cleanupCommand = file_get_contents($root . '/lib/Command/CleanupDemoCommand.php');
$controller = file_get_contents($root . '/lib/Controller/DemoAdminController.php');
$routes = file_get_contents($root . '/appinfo/routes.php');
$info = file_get_contents($root . '/appinfo/info.xml');
$application = file_get_contents($root . '/lib/AppInfo/Application.php');
$listener = file_get_contents($root . '/lib/Listener/DemoContentStateChangedListener.php');
$template = file_get_contents($root . '/templates/admin.php');
$script = file_get_contents($root . '/js/admin.js');
if (in_array(false, [$service, $command, $cleanupCommand, $controller, $routes, $info, $application, $listener, $template, $script], true)) throw new RuntimeException('Datenschutz-Demo-Pack ist unvollstaendig.');
foreach (['DemoAccountProvisioningService', 'DemoContentPackInterface', "PACK_ID = 'flz_data_protection-demo'", 'flz-demo-datenschutz'] as $contract) if (!str_contains($service, $contract)) throw new RuntimeException("Demo-Vertrag fehlt: {$contract}");
foreach (['function packId(', 'function cleanup(', 'function isActive(', 'function setActive(', '->cleanup(', 'demo_content_active'] as $contract) if (!str_contains($service, $contract)) throw new RuntimeException("DemoContentPackInterface-Vertrag fehlt: {$contract}");
foreach (['DataProtectionDemoPackService', '->install()'] as $contract) if (!str_contains($command, $contract)) throw new RuntimeException("Demo-Command delegiert nicht: {$contract}");
foreach (['DataProtectionDemoPackService', '->cleanup()', 'flz_data_protection:demo:cleanup'] as $contract) if (!str_contains($cleanupCommand, $contract)) throw new RuntimeException("Demo-Cleanup-Command delegiert nicht: {$contract}");
foreach (['/api/v1/admin/demo-pack/install', '/api/v1/admin/demo-pack/cleanup', "'verb' => 'POST'"] as $contract) if (!str_contains($routes, $contract)) throw new RuntimeException("Demo-Route fehlt: {$contract}");
foreach (['DemoContentStateChangedEvent', 'DemoContentStateChangedListener'] as $contract) if (!str_contains($application, $contract)) throw new RuntimeException("DemoContentStateChangedEvent-Listener-Registrierung fehlt: {$contract}");
foreach (['DemoContentStateChangedEvent', 'setActive('] as $contract) if (!str_contains($listener, $contract)) throw new RuntimeException("Demo-Event-Listener fehlt: {$contract}");
foreach (['<command>OCA\\FlzDataProtection\\Command\\SeedDemoCommand</command>', '<command>OCA\\FlzDataProtection\\Command\\CleanupDemoCommand</command>'] as $contract) if (!str_contains($info, $contract)) throw new RuntimeException("Command-Registrierung fehlt: {$contract}");
foreach (['private function isAdmin()', '$this->groups->isAdmin(', 'Http::STATUS_FORBIDDEN', 'function cleanup(', '$confirmed !== true'] as $contract) if (!str_contains($controller, $contract)) throw new RuntimeException("Adminschutz fehlt: {$contract}");
if (str_contains($controller, 'NoCSRFRequired')) throw new RuntimeException('Demo-Aktionen umgehen CSRF.');
foreach (['id="flz-dp-demo-confirm"', 'id="flz-dp-demo-install"', 'id="flz-dp-demo-cleanup-confirm"', 'id="flz-dp-demo-cleanup"', 'id="flz-dp-demo-status"'] as $contract) if (!str_contains($template, $contract)) throw new RuntimeException("Demo-Adminoberflaeche fehlt: {$contract}");
foreach (['flz-dp-demo-confirm', 'flz-dp-demo-install', 'flz-dp-demo-cleanup', '/api/v1/admin/demo-pack/install', '/api/v1/admin/demo-pack/cleanup', '{ confirmed: true }'] as $contract) if (!str_contains($script, $contract)) throw new RuntimeException("Demo-Admininteraktion fehlt: {$contract}");

echo "DemoPackContractTest: OK\n";
