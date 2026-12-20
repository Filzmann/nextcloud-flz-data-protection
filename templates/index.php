<?php
script('flz_data_protection', ['retention-view', 'shared/app-shell', 'shared/components', 'shared/overlay', 'admin-access', 'retention-policy', 'retention-execution-profile', 'risk-scope-authorization', 'admin', 'shared/tabs', 'main']);
style('flz_data_protection', 'style');
$showSettings = ($_['canConfigureAdminHistoryRetention'] ?? false)
    || ($_['canConfigureRetentionExecutionProfile'] ?? false)
    || ($_['canConfigureRiskScopeAuthorizations'] ?? false)
    || ($_['canConfigurePermissionAssignments'] ?? false)
    || ($_['canConfigureReviewAssignments'] ?? false);
$showReview = $_['canReviewRetention'] ?? false;
$cockpit = is_array($_['cockpit'] ?? null) ? $_['cockpit'] : null;
$defaultTab = ($showSettings || $showReview) && $cockpit !== null ? 'overview' : ($showReview ? 'review' : 'settings');
$permissionSettings = is_array($_['permissionSettings'] ?? null) ? $_['permissionSettings'] : [];
$permissionDefinitions = is_array($permissionSettings['definitions'] ?? null) ? $permissionSettings['definitions'] : [];
$permissionAssignments = is_array($permissionSettings['assignments'] ?? null) ? $permissionSettings['assignments'] : [];
$organizationGroups = is_array($permissionSettings['organization_groups'] ?? null) ? $permissionSettings['organization_groups'] : [];
$groupOptions = is_array($organizationGroups['options'] ?? null) ? $organizationGroups['options'] : [];
?>

<main id="data-protection-app" class="flz-app-shell" aria-labelledby="data-protection-heading">
<?php require __DIR__ . '/partials/frontend/header.php'; ?>
<?php require __DIR__ . '/partials/frontend/tabs.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-overview.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-settings.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-review.php'; ?>
<?php require __DIR__ . '/partials/frontend/admin-access-overlay.php'; ?>
</main>
