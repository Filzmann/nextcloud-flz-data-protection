<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Controller;

use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterRetentionProvidersEvent;
use OCA\FlzDataProtection\Service\RetentionAccessService;
use OCA\FlzDataProtection\Service\RetentionPreviewAggregator;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCA\FlzDataProtection\Service\AdminHistoryRetentionPolicyService;
use OCA\FlzDataProtection\Service\RetentionExecutionProfileService;
use OCA\FlzDataProtection\Service\RetentionExecutionActivationService;
use OCA\FlzDataProtection\Service\RiskScopeAuthorizationService;
use OCA\FlzDataProtection\Service\DataProtectionPermissionChecker;
use OCA\FlzDataProtection\Service\DpoFirstStartService;
use OCA\FlzDataProtection\Service\PermissionAssignmentsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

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
        private RetentionPreviewAggregator $retentionPreview,
        private IURLGenerator $url,
        private \OCP\EventDispatcher\IEventDispatcher $events,
        private ?DpoFirstStartService $dpoFirstStart = null,
        private ?IUserSession $userSession = null,
        private ?IGroupManager $groups = null,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse|RedirectResponse {
        // DPO-Erststart: native Admins landen bei offenem Erststart zuerst auf der Erststart-Seite.
        if ($this->dpoFirstStart !== null && !$this->dpoFirstStart->firstStartDone() && $this->isCurrentUserAdmin()) {
            return new RedirectResponse($this->url->linkToRoute('flz_data_protection.page.firstStart'));
        }
        $canManageAdminAccess = $this->adminAccess->canManageGrants();
        // Das getrennte Historienleserecht bleibt app-lokal an PermissionAssignmentsService gebunden.
        $canReadAdminAccessHistory = $this->authorization->has(PermissionAssignmentsService::TEMPORARY_ADMIN_ACCESS_HISTORY_READ);
        $showMissingAdminGrant = $this->adminAccess->currentAdminNeedsGrant();
        $canConfigureRetentionExecutionProfile = $this->retentionExecutionProfile->canConfigure();
        $canConfigurePermissionAssignments = $this->authorization->has(PermissionAssignmentsService::PERMISSION_ASSIGNMENTS_CONFIGURE);
        $canConfigureReviewAssignments = $this->authorization->has(PermissionAssignmentsService::REVIEW_ASSIGNMENTS_CONFIGURE);
        $canReviewRetention = $this->retentionAccess->canReview();
        $showSettings = $this->adminHistoryRetention->canConfigure()
            || $canConfigureRetentionExecutionProfile
            || $this->riskScopeAuthorization->canConfigure()
            || $canConfigurePermissionAssignments
            || $canConfigureReviewAssignments;
        $cockpit = null;
        if ($showSettings || $canReviewRetention) {
            $cockpit = $this->cockpitPayload($canReviewRetention);
        }
        return new TemplateResponse(Application::APP_ID, 'index', [
            'canReviewRetention' => $canReviewRetention,
            'cockpit' => $cockpit,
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

    #[NoCSRFRequired]
    public function firstStart(): TemplateResponse {
        // Admin-only: direkter Aufruf ohne natives Admin-Recht endet mit HTTP 403.
        if (!$this->isCurrentUserAdmin()) {
            $response = new TemplateResponse(Application::APP_ID, 'denied');
            $response->setStatus(Http::STATUS_FORBIDDEN);

            return $response;
        }

        return new TemplateResponse(Application::APP_ID, 'first-start', [
            'dpoSetup' => $this->dpoFirstStart?->state() ?? [],
        ]);
    }

    private function isCurrentUserAdmin(): bool {
        $user = $this->userSession?->getUser();

        return $user !== null && $this->groups !== null && $this->groups->isAdmin($user->getUID());
    }

    /**
     * Uebersichtsdaten fuer das Cockpit (nur fuer fachlich berechtigte Nutzer).
     * Die persoenliche Art.-15-Auskunft bleibt auf die persoenlichen
     * Nextcloud-Einstellungen (Abschnitt Datenschutz) begrenzt.
     *
     * @return array<string, mixed>
     */
    private function cockpitPayload(bool $canReviewRetention): array {
        $openCandidates = null;
        if ($canReviewRetention) {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $preview = $this->retentionPreview->collect($now->format('c'), 200);
            $openCandidates = 0;
            foreach ($preview['providers'] as $providerReport) {
                $openCandidates += count($providerReport['candidates'] ?? []);
                if (($providerReport['continuations'] ?? []) !== []) {
                    $openCandidates++;
                }
            }
        }

        $activeGrants = 0;
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($this->adminAccess->state()['history'] ?? [] as $grant) {
            $revokedAt = $grant['revokedAt'] ?? null;
            $endsAt = $grant['endsAt'] ?? null;
            if ($revokedAt === null && $endsAt instanceof \DateTimeInterface && $endsAt > $now) {
                $activeGrants++;
            }
        }

        $personalEvent = new RegisterPersonalDataProvidersEvent();
        try {
            $this->events->dispatchTyped($personalEvent);
        } catch (\Throwable) {
            // Discovery-Fehler bleiben als Status sichtbar, brechen das Cockpit nicht.
        }
        $retentionEvent = new RegisterRetentionProvidersEvent();
        try {
            $this->events->dispatchTyped($retentionEvent);
        } catch (\Throwable) {
            // Discovery-Fehler bleiben als Status sichtbar, brechen das Cockpit nicht.
        }

        return [
            'providersRegistered' => count($personalEvent->providers()) + count($personalEvent->registrationFailures()),
            'retentionProvidersRegistered' => count($retentionEvent->providers()) + count($retentionEvent->registrationFailures()),
            'retentionReviewAvailable' => $canReviewRetention,
            'openReviewCandidates' => $openCandidates,
            'activeAdminGrants' => $activeGrants,
            'selfServiceUrl' => $this->url->linkToRoute('settings.PersonalSettings.index') . '#' . Application::APP_ID,
        ];
    }
}
