<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Controller;

use DomainException;
use InvalidArgumentException;
use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Service\RetentionRestoreRevalidationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Serverseitiger Post-Restore-Revalidierungs-Pfad (DP-09): nur native
 * Nextcloud-Admins dürfen auslösen oder lesen (deny by default); das Schreiben
 * bleibt CSRF-geschützt.
 */
final class RetentionRestoreRevalidationController extends Controller {
    public function __construct(
        IRequest $request,
        private RetentionRestoreRevalidationService $service,
        private IL10N $l10n,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoCSRFRequired]
    public function show(): JSONResponse {
        if (!$this->service->canRevalidate()) return $this->denied();
        return new JSONResponse(['status' => $this->service->status()]);
    }

    public function revalidate(?string $asOf = null): JSONResponse {
        if (!$this->service->canRevalidate()) return $this->denied();
        try {
            return new JSONResponse(['report' => $this->service->revalidate($asOf)]);
        } catch (DomainException $error) {
            return new JSONResponse(['message' => $this->l10n->t($error->getMessage())], Http::STATUS_CONFLICT);
        } catch (InvalidArgumentException $error) {
            return new JSONResponse(['message' => $this->l10n->t($error->getMessage())], Http::STATUS_BAD_REQUEST);
        }
    }

    private function denied(): JSONResponse {
        return new JSONResponse(['message' => $this->l10n->t('Zugriff verweigert.')], Http::STATUS_FORBIDDEN);
    }
}
