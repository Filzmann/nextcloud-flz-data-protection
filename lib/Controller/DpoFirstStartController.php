<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Controller;

use DomainException;
use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Service\DpoFirstStartService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * DPO-Erststart des Datenschutz-Centers (FLZ-DP-DPO-FIRSTSTART).
 *
 * Vertrag:
 * - Nur native Nextcloud-Admins sehen den Stand und dürfen speichern
 *   (serverseitiger Admin-Check; UI-Sichtbarkeit erteilt kein Recht).
 * - Lesen ist GET mit NoCSRFRequired; Schreiben (save) bleibt CSRF-geschützt
 *   (kein NoCSRFRequired) und wird nur für Admins ausgeführt.
 * - Gespawnt wird ausschließlich die kanonische Gruppe `Datenschutzbeauftragte`.
 */
final class DpoFirstStartController extends Controller
{
    public function __construct(
        IRequest $request,
        private DpoFirstStartService $dpoFirstStart,
        private IUserSession $userSession,
        private IGroupManager $groups,
        private LoggerInterface $logger,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function get(): DataResponse
    {
        if (!$this->isCurrentUserAdmin()) {
            return new DataResponse(['ok' => false, 'message' => 'Nur native Nextcloud-Admins dürfen den DPO-Erststart einsehen.'], Http::STATUS_FORBIDDEN);
        }

        return new DataResponse(['ok' => true, 'setup' => $this->dpoFirstStart->state()]);
    }

    #[NoAdminRequired]
    public function save(string $mode = '', string $group_id = ''): DataResponse
    {
        if (!$this->isCurrentUserAdmin()) {
            return new DataResponse(['ok' => false, 'message' => 'Nur native Nextcloud-Admins dürfen die DPO-Rolle speichern.'], Http::STATUS_FORBIDDEN);
        }

        try {
            $setup = $this->dpoFirstStart->save([
                'mode' => $mode,
                'group_id' => $group_id,
            ]);

            return new DataResponse(['ok' => true, 'setup' => $setup]);
        } catch (DomainException $e) {
            return new DataResponse(['ok' => false, 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        } catch (Throwable $e) {
            $this->logger->error('DPO-Erststart des Datenschutz-Centers fehlgeschlagen', ['app' => Application::APP_ID, 'exception' => $e]);

            return new DataResponse(['ok' => false, 'message' => 'Die DPO-Rolle konnte nicht gespeichert werden.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    private function isCurrentUserAdmin(): bool
    {
        $user = $this->userSession->getUser();

        return $user !== null && $this->groups->isAdmin($user->getUID());
    }
}
