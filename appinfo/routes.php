<?php

declare(strict_types=1);

return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
        ['name' => 'page#firstStart', 'url' => '/erststart', 'verb' => 'GET'],
        ['name' => 'dpo_first_start#get', 'url' => '/api/v1/dpo-first-start', 'verb' => 'GET'],
        ['name' => 'dpo_first_start#save', 'url' => '/api/v1/dpo-first-start', 'verb' => 'POST'],
        ['name' => 'self_service#report', 'url' => '/api/v1/self-service-report', 'verb' => 'GET'],
        ['name' => 'retention_review#report', 'url' => '/api/v1/retention-review', 'verb' => 'GET'],
        ['name' => 'retention_settings#save', 'url' => '/api/v1/retention-settings', 'verb' => 'POST'],
        ['name' => 'admin_history_retention_policy#show', 'url' => '/api/v1/admin-history-retention-policy', 'verb' => 'GET'],
        ['name' => 'admin_history_retention_policy#save', 'url' => '/api/v1/admin-history-retention-policy', 'verb' => 'PUT'],
        ['name' => 'admin_history_retention_policy#review', 'url' => '/api/v1/admin-history-retention-policy/review', 'verb' => 'POST'],
        ['name' => 'retention_execution_profile#show', 'url' => '/api/v1/retention-execution-profile', 'verb' => 'GET'],
        ['name' => 'retention_execution_profile#save', 'url' => '/api/v1/retention-execution-profile', 'verb' => 'PUT'],
        ['name' => 'retention_execution_activation#show', 'url' => '/api/v2/retention-execution-activation', 'verb' => 'GET'],
        ['name' => 'retention_execution_activation#save', 'url' => '/api/v2/retention-execution-activation', 'verb' => 'PUT'],
        ['name' => 'retention_restore_revalidation#show', 'url' => '/api/v2/retention-restore-revalidation', 'verb' => 'GET'],
        ['name' => 'retention_restore_revalidation#revalidate', 'url' => '/api/v2/retention-restore-revalidation', 'verb' => 'POST'],
        ['name' => 'risk_scope_authorization#show', 'url' => '/api/v1/risk-scope-authorizations', 'verb' => 'GET'],
        ['name' => 'risk_scope_authorization#save', 'url' => '/api/v1/risk-scope-authorizations', 'verb' => 'PUT'],
        ['name' => 'temporary_admin_access#status', 'url' => '/api/v1/admin/full-access', 'verb' => 'GET'],
        ['name' => 'temporary_admin_access#activate', 'url' => '/api/v1/admin/full-access', 'verb' => 'POST'],
        ['name' => 'temporary_admin_access#revoke', 'url' => '/api/v1/admin/full-access/{targetUid}', 'verb' => 'DELETE'],
        ['name' => 'demo_admin#install', 'url' => '/api/v1/admin/demo-pack/install', 'verb' => 'POST'],
        ['name' => 'demo_admin#cleanup', 'url' => '/api/v1/admin/demo-pack/cleanup', 'verb' => 'POST'],
    ],
];
