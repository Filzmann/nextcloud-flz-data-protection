<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Settings;

use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Service\DataProtectionPermissionChecker;
use OCA\FlzDataProtection\Service\PermissionAssignmentsService;
use OCA\FlzDataProtection\Service\RetentionAccessService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;

final class Personal implements ISettings {
    public function __construct(
        private RetentionAccessService $retentionAccess,
        private DataProtectionPermissionChecker $authorization,
        private IURLGenerator $url,
    ) {
    }

    public function getForm(): TemplateResponse {
        // Fachlich berechtigte Datenschutzrollen sehen zusaetzlich den gesammelten
        // Verweis auf das Cockpit; die Art.-15-Auskunft bleibt fuer alle Nutzer hier.
        $showCockpitLink = $this->retentionAccess->canReview()
            || $this->retentionAccess->canConfigure()
            || $this->authorization->has(PermissionAssignmentsService::PERMISSION_ASSIGNMENTS_CONFIGURE)
            || $this->authorization->has(PermissionAssignmentsService::REVIEW_ASSIGNMENTS_CONFIGURE)
            || $this->authorization->has(PermissionAssignmentsService::RISK_SCOPE_CONFIGURE)
            || $this->authorization->has(PermissionAssignmentsService::ADMIN_HISTORY_RETENTION_CONFIGURE)
            || $this->authorization->has(PermissionAssignmentsService::EXECUTION_PROFILE_CONFIGURE);

        return new TemplateResponse(Application::APP_ID, 'personal', [
            'showCockpitLink' => $showCockpitLink,
            'cockpitUrl' => $this->url->linkToRoute('flz_data_protection.page.index'),
        ]);
    }

    public function getSection(): string {
        return Application::APP_ID;
    }

    public function getPriority(): int {
        return 10;
    }
}
