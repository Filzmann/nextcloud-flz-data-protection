<?php

declare(strict_types=1);

namespace OC {
    if (!class_exists(CapabilitiesManager::class)) {
        class CapabilitiesManager {
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array { return []; }
        }
    }
}

namespace {
    use OCA\FlzDataProtection\Listener\StandaloneNavigationListener;
    use OCP\App\IAppManager;
    use OC\CapabilitiesManager;
    use OCP\EventDispatcher\Event;
    use OCP\IL10N;
    use OCP\INavigationManager;
    use OCP\IURLGenerator;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

    // Test fixtures
    $user = new class implements IUser {
        public function getUID(): string { return 'tester'; }
    };
    $session = new class($user) implements IUserSession {
        public function __construct(private IUser $user) {}
        public function getUser(): ?IUser { return $this->user; }
    };
    $noSession = new class implements IUserSession {
        public function getUser(): ?IUser { return null; }
    };
    $url = new class implements IURLGenerator {
        public function linkToRoute(string $routeName, array $arguments = []): string { return $routeName; }
        public function linkToRouteAbsolute(string $routeName, array $arguments = []): string { return $routeName; }
        public function imagePath(string $appName, string $file): string { return "$appName/$file"; }
    };
    $l10n = new class implements IL10N {
        public function getLanguageCode(): string { return 'de'; }
        public function t(string $text, array $parameters = []): string { return $text; }
    };

    function createAppManager(bool $orgsuiteEnabled): IAppManager {
        return new class($orgsuiteEnabled) implements IAppManager {
            public function __construct(private bool $enabled) {}
            public function isInstalled($appId) { return true; }
            public function isEnabledForUser(string $appId, ?IUser $user = null): bool {
                return $this->enabled && $appId === 'orgsuite';
            }
        };
    }

    function createCapabilitiesManager(array $capabilities, bool $throws = false): CapabilitiesManager {
        return new class($capabilities, $throws) extends CapabilitiesManager {
            public function __construct(private array $capabilities, private bool $throws) {}
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array {
                if ($this->throws) { throw new \RuntimeException('capabilities broken'); }
                return $this->capabilities;
            }
        };
    }

    function createNavigationManager(): INavigationManager {
        return new class implements INavigationManager {
            public array $entries = [];
            public function add(callable $entry): void { $this->entries[] = $entry; }
        };
    }

    function assertNavigationCount(INavigationManager $nav, int $expectedCount, string $testName): void {
        if (count($nav->entries) !== $expectedCount) {
            throw new RuntimeException("$testName: Expected $expectedCount entries, got " . count($nav->entries));
        }
    }

    /** Exakter Entry-Vergleich gegen den app-lokalen Eintrag. */
    function assertNavigationEntryExact(INavigationManager $nav, array $expected, string $testName): void {
        if (!isset($nav->entries[0])) {
            throw new RuntimeException("$testName: Entry at index 0 not found");
        }
        $entry = ($nav->entries[0])();
        if ($entry !== $expected) {
            throw new RuntimeException(
                "$testName: Entry mismatch\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($entry, true)
            );
        }
    }

    /** App-lokaler Navigationseintrag (id, order 92, Name, Route). */
    $expectedEntry = [
        'id' => 'flz_data_protection',
        'type' => INavigationManager::TYPE_APPS,
        'app' => 'flz_data_protection',
        'href' => 'flz_data_protection.page.index',
        'icon' => 'flz_data_protection/app.svg',
        'name' => 'Datenschutz',
        'order' => 92,
    ];

    // Fremdes Event wird ignoriert.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n))->handle(new Event());
    assertNavigationCount($nav, 0, 'Test (0) fremdes Event');

    // Kein eingeloggter Nutzer: keine Navigation.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($noSession, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (0b) ohne Session');

    // (a) orgsuite nicht aktiviert -> eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(false), $nav, createCapabilitiesManager([]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (a)');
    assertNavigationEntryExact($nav, $expectedEntry, 'Test (a)');

    // (b) orgsuite aktiv + menu_enabled=true -> kein eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (b)');

    // (c) orgsuite aktiv + menu_enabled=false -> eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => false]]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (c)');
    assertNavigationEntryExact($nav, $expectedEntry, 'Test (c)');

    // (d) orgsuite aktiv + Capability-Zugriff wirft -> kein eigener Eintrag (defensiver Default).
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager([], throws: true), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (d)');

    // (d2) orgsuite aktiv + Capability fehlt komplett -> kein eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager([]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (d2)');

    // (e) orgsuite aktiv + menu_apps.ds enthaelt flz_data_protection -> kein eigener Eintrag (Datenschutz-Suite).
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar'], 'br' => ['brtop'], 'ds' => ['flz_permission_matrix', 'flz_data_protection']]]]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (e)');

    // (e2) alte OrgSuite ohne ds-Schluessel, App-ID nur in menu_apps.flz -> kein eigener Eintrag (Abwaertskompatibilitaet).
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar', 'flz_data_protection'], 'br' => ['brtop']]]]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (e2)');

    // (f) menu_apps-Fallback: orgsuite aktiv + menu_enabled=true + eigene App-ID fehlt in menu_apps.ds -> eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['flz' => ['flzcalendar'], 'br' => ['brtop'], 'ds' => ['flz_permission_matrix']]]]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (f) menu_apps-Fallback');
    assertNavigationEntryExact($nav, $expectedEntry, 'Test (f) menu_apps-Fallback');

    // (g) orgsuite aktiv + menu_enabled=true + menu_apps fehlt (alte OrgSuite) -> kein eigener Eintrag (Abwaertskompatibilitaet).
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => true]]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (g)');

    // (h) menu_enabled ist kein bool -> ungueltige Capability, kein eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, createCapabilitiesManager(['orgsuite' => ['menu_enabled' => 'yes', 'menu_apps' => ['ds' => []]]]), $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (h)');

    // (i) null CapabilitiesManager (Fallback-Reader) + orgsuite nicht aktiviert -> eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(false), $nav, null, $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 1, 'Test (i)');
    assertNavigationEntryExact($nav, $expectedEntry, 'Test (i)');

    // (j) null CapabilitiesManager (Fallback-Reader) + orgsuite aktiv -> kein eigener Eintrag.
    $nav = createNavigationManager();
    (new StandaloneNavigationListener($session, createAppManager(true), $nav, null, $url, $l10n))->handle(new LoadAdditionalEntriesEvent());
    assertNavigationCount($nav, 0, 'Test (j)');

    echo "Data Protection standalone navigation tests passed\n";
}
