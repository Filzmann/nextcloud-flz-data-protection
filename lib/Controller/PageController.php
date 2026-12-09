<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Controller;

use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Service\RetentionAccessService;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCA\FlzDataProtection\Service\AdminHistoryRetentionPolicyService;
use OCA\FlzDataProtection\Service\RetentionExecutionProfileService;
use OCA\FlzDataProtection\Service\RetentionExecutionActivationService;
use OCA\FlzDataProtection\Service\RiskScopeAuthorizationService;
use OCA\FlzDataProtection\Service\DataProtectionPermissionChecker;
use OCA\FlzDataProtection\Service\PermissionAssignmentsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

final class PageController extends Controller {
    public function __construct(
        IRequest $request,
        private RetentionAccessService $retentionAccess,
        private TemporaryAdminAccessManager $adminAccess,
        private AdminHistoryRetentionPolicyService $adminHistoryRetention,
        private RetentionExecutionProfileService $retentionExecutionProfile,
        private RetentionExecutionActivationService $retentionExecutionActivation,
        private RiskScopeAuthorizationService $riskScopeAuthorization,
        private DataProtectionPermissionChecker $authorization,
        private PermissionAssignmentsService $permissionAssignments,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse {
        $canManageAdminAccess = $this->adminAccess->canManageGrants();
        // Das getrennte Historienleserecht bleibt app-lokal an PermissionAssignmentsService gebunden.
        $canReadAdminAccessHistory = $this->authorization->has(PermissionAssignmentsService::TEMPORARY_ADMIN_ACCESS_HISTORY_READ);
        $showMissingAdminGrant = $this->adminAccess->currentAdminNeedsGrant();
        $canConfigureRetentionExecutionProfile = $this->retentionExecutionProfile->canConfigure();
        $canConfigurePermissionAssignments = $this->authorization->has(PermissionAssignmentsService::PERMISSION_ASSIGNMENTS_CONFIGURE);
        $canConfigureReviewAssignments = $this->authorization->has(PermissionAssignmentsService::REVIEW_ASSIGNMENTS_CONFIGURE);
        return new TemplateResponse(Application::APP_ID, 'index', [
            'canReviewRetention' => $this->retentionAccess->canReview(),
            'canManageAdminAccess' => $canManageAdminAccess,
            'canReadAdminAccessHistory' => $canReadAdminAccessHistory,
            'showMissingAdminGrant' => $showMissingAdminGrant,
            'showAdminAccessLink' => $showMissingAdminGrant && $canManageAdminAccess,
            'canConfigureAdminHistoryRetention' => $this->adminHistoryRetention->canConfigure(),
            'canConfigureRetentionExecutionProfile' => $canConfigureRetentionExecutionProfile,
            'canConfigureRetentionExecutionActivation' => $this->retentionExecutionActivation->canConfigure(),
            'canConfigureRiskScopeAuthorizations' => $this->riskScopeAuthorization->canConfigure(),
            'canConfigurePermissionAssignments' => $canConfigurePermissionAssignments,
            'canConfigureReviewAssignments' => $canConfigureReviewAssignments,
            'permissionSettings' => ($canConfigurePermissionAssignments || $canConfigureReviewAssignments)
                ? $this->permissionAssignments->state()
                : null,
            'retentionExecutionProfileSetupRequired' => $canConfigureRetentionExecutionProfile
                && $this->retentionExecutionProfile->status()['setupRequired'] === true,
        ]);
    }
}
