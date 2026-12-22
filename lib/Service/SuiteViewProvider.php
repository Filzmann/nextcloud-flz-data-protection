<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Service;

use OCP\IL10N;
use OCP\IUser;

/** Nur kontobezogene Sichtbarkeit, ohne das Laden einzelner Fachdaten. */
final class SuiteViewProvider
{
    public function __construct(
        private DataProtectionAuthorizationService $access,
        private RetentionAccessService $retention,
        private IL10N $l10n,
    )
    {
    }

    /** @return array{visible:bool,sections:list<array{label:string,controls:list<string>}>,complete:bool} */
    public function view(IUser $target, bool $includeControls): array
    {
        $uid = $target->getUID();
        $sections = [];
        $review = $this->access->hasFor($uid, PermissionAssignmentsService::RETENTION_REVIEW)
            || $this->retention->hasReviewGrant($uid);
        $settings = [];
        if ($this->access->hasFor($uid, PermissionAssignmentsService::PERMISSION_ASSIGNMENTS_CONFIGURE)
            || $this->access->hasFor($uid, PermissionAssignmentsService::REVIEW_ASSIGNMENTS_CONFIGURE))
        {
            $settings[] = $this->l10n->t('Datenschutz-Rechtematrix');
        }
        if ($this->access->hasFor($uid, PermissionAssignmentsService::ADMIN_HISTORY_RETENTION_CONFIGURE))
        {
            $settings[] = $this->l10n->t('Aufbewahrungsprüfung der Adminfreigabehistorie');
        }
        if ($this->access->hasFor($uid, PermissionAssignmentsService::EXECUTION_PROFILE_CONFIGURE))
        {
            $settings[] = $this->l10n->t('Optionale lokale Rechts- und Betriebsdokumentation');
        }
        if ($this->access->hasFor($uid, PermissionAssignmentsService::RISK_SCOPE_CONFIGURE))
        {
            $settings[] = $this->l10n->t('Freigabe risikoreicher Funktionen');
        }
        $visible = $settings !== [] || $review;
        if ($visible && $includeControls)
        {
            $sections[] = ['label' => $this->l10n->t('Übersicht'), 'controls' => []];
            if ($review)
            {
                $sections[] = [
                    'label' => $this->l10n->t('REVIEW'),
                    'controls' => [$this->l10n->t('Datenschutz-REVIEW-Kandidaten')],
                ];
            }
            if ($settings !== [])
            {
                $sections[] = ['label' => $this->l10n->t('Einstellungen'), 'controls' => $settings];
            }
        }

        return [
            'visible' => $visible,
            'sections' => $sections,
            'complete' => !$visible || !$includeControls,
        ];
    }
}
