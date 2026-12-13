<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\Listener;

use OCA\FlzDataProtection\AppInfo\Application;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\SuiteNavigation\StandaloneNavigationListener as SuiteStandaloneNavigationListener;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\SuiteNavigation\SuiteMenuReader;
use OCP\App\IAppManager;
use OC\CapabilitiesManager;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * Dünne app-spezifische Subklasse des Kategorie-A-Moduls SuiteNavigation aus
 * dem gebündelten flz_shared 0.5.0 (Vendor-Autoloader). Die Consumer-Regel
 * des öffentlichen orgsuite-SuiteMenuCapability-Vertrags (Fallback-Regel
 * Simon 2026-12-01) liegt zentral im Vendor-Modul: eigener Hauptnavigationseintrag
 * nur, wenn orgsuite nicht aktiviert ist, das Suite-Menü deaktiviert ist
 * (menu_enabled === false) oder die eigene App-ID fehlt in menu_apps der
 * eigenen Suite. Der Capability-Vertrag wird ausschließlich über den
 * DI-registrierten nativen CapabilitiesManager (Vendor SuiteMenuReader auf
 * OC\CapabilitiesManager; NC 35: keine öffentliche OCP-Reader-Schnittstelle) gelesen. App-lokal bleiben nur App-ID, Suite und der
 * Eintrag selbst. Navigation erteilt keine Rechte; die serverseitige
 * Berechtigungsprüfung bleibt alleinige Autorität.
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
final class StandaloneNavigationListener extends SuiteStandaloneNavigationListener {
    private const ORDER = 92;

    public function __construct(
        IUserSession $userSession,
        IAppManager $appManager,
        INavigationManager $navigation,
        ?CapabilitiesManager $capabilitiesManager,
        private IURLGenerator $url,
        private IL10N $l10n,
    ) {
        parent::__construct(
            $userSession,
            $appManager,
            $navigation,
            new SuiteMenuReader($capabilitiesManager),
            Application::APP_ID,
            \OCA\FlzDataProtection\ProductFamily\ProductFamily::FAMILY,
            fn (): array => [
                'id' => Application::APP_ID,
                'type' => INavigationManager::TYPE_APPS,
                'app' => Application::APP_ID,
                'href' => $this->url->linkToRoute(Application::APP_ID . '.page.index'),
                'icon' => $this->url->imagePath(Application::APP_ID, 'app.svg'),
                'name' => $this->l10n->t('Datenschutz'),
                'order' => self::ORDER,
            ],
        );
    }
}
