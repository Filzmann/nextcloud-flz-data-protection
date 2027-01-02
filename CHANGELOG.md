# Changelog

## Unreleased

- PermissionChangeHandler: `DataProtectionPermissionChangeHandler` (Detailed-Vertrag) registriert flz_data_protection am `right-change`-Event der flz_permission_matrix; Grant/Revoke schreibt über `PermissionAssignmentsService::setGroupAssigned()` die native Zuordnung (`permission_assignments_v1`). Die native Schutzregel (mindestens eine Gruppe pro Recht) bleibt erhalten. Test: `tests/unit/PermissionChangeHandlerTest.php`; PHP-/JS-Suiten grün.

- Capability-Konstanten (2026-12-29): `PermissionAssignmentsService` um `EXECUTION_ACTIVATION_CONFIGURE = 'retention.execution.configure'` ergänzt; `DataProtectionPermissionProvider` verwendet für alle Matrix-Keys durchgehend die Service-Konstanten statt Literalen (`retention.review`, `retention.execution-profile.configure`, `risk-scope.configure`, `retention.execution.configure`). Runtime-Erzwingung bestand bereits (`RetentionExecutionActivationService::canConfigure`, nur native Admins). PHP- und JS-Suite grün.

- Store-Zertifikat (2026-12-28): Zertifikats-PR nextcloud/app-certificate-requests#1573 gemerged 2026-12-10T16:32:57Z (mgallien); `flz_data_protection.crt` aus upstream master nach `~/.nextcloud/certificates/` geholt (SHA-256 `69cf22c6f5c0562620f90e9df5566c29401381396dc7cbabe188fe5e7bf73542`) und verifiziert — CN=flz_data_protection, Issuer NC Code Signing Intermediate, gültig bis 2037-03-17, key↔cert-Pubkey-Match OK. Signierter Store-Kandidat und Release bleiben zurückgehalten bis zur Freigabe (MKT-DP-02).

- DPO-Erststart (FLZ-DP-DPO-FIRSTSTART, 2026-12-28): Neuer `DpoFirstStartService` + `DpoFirstStartController` (`GET/POST /api/v1/dpo-first-start`; POST CSRF-geschützt, serverseitiger nativer Admin-Check, 403/400 sauber). Kanonische Gruppe `Datenschutzbeauftragte`, app-lokale Pinne `dpo_group`, `first_start_done`; Modi `select`/`spawn` (idempotent via flz_shared `GroupProvisioningService`)/`defer`. `PageController::index` leitet native Admins bei offenem Erststart auf die neue admin-only Erststart-Seite (`page#firstStart`, `/erststart`, 403 ohne Admin-Recht) um; Templates `first-start.php`/`denied.php` + Partial + `js/first-start.js`; l10n-Kataloge ergänzt (dabei pre-existing Syntaxfehler in den l10n-JS-Katalogen repariert). TDD: `DpoFirstStartServiceTest` (7 Fälle) + `DpoFirstStartControllerTest` (403/200/400-Allow-Deny); zentrale OCP-Stubs additiv erweitert (IGroup, IGroupManager::get/search/createGroup, IAppConfig-Getter, DataResponse). `php tests/run.php` und `node tests/run-js.mjs` exit 0.

- FR-02 Teil 4 (2026-12-20): Öffentlicher V1-Handshake vollständig — neue `lib/PublicApi/V1/Contract.php` (APP_ID/VERSION `1.0`/`supports()`), `ProductFamilyCapability` deklariert additiv `version = Contract::VERSION`; bestehende Vertragskonstanten (`CONTRACT_VERSION`) an `Contract::VERSION` gekoppelt. Test: `tests/Contract/ProductFamilyCapabilityV1ContractTest.php` (Handshake, Version im Payload, exakte V1-Schlüsselmenge); PHP-Suite grün.

- Demo-Content-Vertrag V1 (DC-01) umgesetzt: neues flz_shared-Bundle 0.9.3 (PHP) / 0.7.0 (Browser); `DataProtectionDemoPackService` (Pack-ID `flz_data_protection-demo`, Demo-Gruppe `flz-demo-datenschutz` mit zwei synthetischen Demokonten über die gemeinsame Suite-Demokonto-Registry, idempotentes cleanup()), `DemoAdminController` (nur native Admins, `confirmed === true`, CSRF-geschützte POST-Routen `/api/v1/admin/demo-pack/install|cleanup`, interne Fehler als generische HTTP-500 ohne technische Details), occ-Kommandos `flz_data_protection:demo:seed` und `flz_data_protection:demo:cleanup`, `DemoContentStateChangedListener` (registriert in `Application`), Admin-Template- und `js/admin.js`-Sektion mit Bestätigungs-Checkboxen. Tests: `DemoPackContractTest`, `DemoPackCleanupTest` (inkl. Fremdschutz und Idempotenz), `DemoAdminCleanupControllerTest` (400/403/500-Allow-Deny), `DemoContentStateChangedListenerTest`; l10n-Kataloge (en/en_GB/de/de_DE) ergänzt — `php tests/run.php`, `node tests/run-js.mjs`, `tests/Ui/L10nCatalogContractTest.php` grün.
- Retention-V2-Vertrag (DP-09) fertig ausgebaut: zentrale Hold-Auswertung im `RetentionExecutionCoordinator` (jeder V2-Kandidat wird vor `execute()` gegen `RetentionHoldRepositoryInterface::activeFor` gesperrt, Hold-Repository-Fehler fail-closed, rein gehaltene Charges ohne `execute()`); neue Post-Restore-Revalidierung `RetentionRestoreRevalidationService` (prüft nach Restore Aktivierung, Policy-Abdeckung, Providerkompatibilität, Trigger, Holds und Expiry per Dry Run, reaktiviert niemals Daten, persistiert jeden Lauf revisionsgesichert append-only in neuer additiver, idempotenter Tabelle `flz_dp_retention_restore` via Migration `Version000008Date20261219001`); neuer admin-only Endpunkt `POST/GET /api/v2/retention-restore-revalidation` (nur native Admins, deny by default, Schreiben CSRF-geschützt); neues V2-Provider-Contract-Test-Kit `PublicApi/V2/Testing/RetentionExecutionProviderContractTestKit` inkl. Hold-Konsistenz, Wiederholbarkeit und Token-Manipulationsschutz; `RetentionExecutionPolicy::trigger()` als additiver Getter; appinfo-Version auf `0.1.6` erhöht (Upgrade-Erkennung der neuen Migration). Tests: `RetentionExecutionHoldGateTest`, `RetentionRestoreRevalidationTest`, `RetentionRestoreRevalidationControllerContractTest`, `RetentionRestoreRevalidationMigrationContractTest` (Fresh Install + Upgrade mit synthetischen Bestandsdaten + Idempotenz), `RetentionRestoreRevalidationRepositoryContractTest`, `RetentionExecutionProviderContractKitTest`, `RetentionV2AuthorizationBoundaryTest` (Aktivierung nur native Admins, DPO-Gruppe steuert fachliche Prüfung) — `php tests/run.php` und `node tests/run-js.mjs` exit 0, L10n-Katalogvertrag grün.
- Retention-V2 Runtime-Smoke (DP-09), erweitert um Restore-Quarantäne: `tests/retention-v2-ddev-smoke.sh` + `.php` gegen die echte MariaDB der DDEV-Instanz (NC 35.0.3.2) bestanden — simulierter Backup-Restore des gelöschten Admin-Grants: wiederhergestellte Freigabe wird nicht reaktiviert (`activeFor` liefert null), Datensatz wird erneut als Kandidat geplant und in eigener Transaktion erneut gelöscht; zusätzlich Blocker-Nachweis: technische Aktivierung mit überfälliger `verification_due_at` erzeugt `technical_verification_due`, `executionAvailable` bleibt false und der Koordinator läuft fail-closed (`blocked`); synthetische Daten aufgeräumt (0 Restzeilen in `flz_dp_admin_access`, `flz_dp_retention_holds`, `flz_dp_retention_exec`).
- Retention-V2 Runtime-Smoke (DP-09): `tests/retention-v2-ddev-smoke.sh` + `.php` gegen die echte MariaDB der DDEV-Instanz (NC 35.0.3.2) bestanden — Plan (2 fällige Kandidaten), Hold blockiert Löschung, transaktionale Löschung nur des nicht gehaltenen Datensatzes, Wiederholung ohne Lost Update (stale), manipulierter Token wird als stale abgelehnt, nach Hold-Release Löschung, Koordinator fail-closed (blocked) ohne technische Aktivierung; synthetische Daten aufgeräumt (0 Restzeilen). Dabei echte Runtime-Bugs gefixt: `RetentionHoldRepository::place`, `RetentionExecutionActivationRepository::appendIfCurrent`, `RiskScopeAuthorizationRepository` und `RetentionExecutionProfileRepository` nutzten benannte Parameter in INSERT-VALUES (auf MariaDB/PDO nicht ausführbar) — jetzt positionale Parameter; PHP-Suiten grün.
- Standalone-Navigation (Suite flz, MKT-SUITE-02): flz_shared-Bundle auf 0.5.0 (PHP) / 0.4.0 (Browser) aktualisiert; neuer `StandaloneNavigationListener` (Subklasse des Kategorie-A-Moduls `SuiteNavigation`, App-ID `flz_data_protection`, Suite `flz`, Order 92, Label „Datenschutz", Route `flz_data_protection.page.index`), registriert in `Application` via `LoadAdditionalEntriesEvent`; eigener Eintrag nur ohne aktive OrgSuite / bei menu_enabled=false / fehlender App-ID in menu_apps (fail-closed). Test `tests/unit/StandaloneNavigationListenerTest.php` (12 Fälle inkl. Negativfälle); PHP-/JS-Suiten grün. OCP-Teststubs um `IL10N::t`, `IURLGenerator::linkToRoute`, `IAppManager::isEnabledForUser`, `INavigationManager`, `LoadAdditionalEntriesEvent` ergänzt.
- info.xml: Marketing-Positionierung (DSGVO/Self-Hosted/AGPL, Filzmann-Brand) in name/summary/description; website-URL ergaenzt; l10n-Kataloge synchronisiert.
- Browser-Bundle auf flz_shared-Paket 0.4.0 aktualisiert (`js/shared` jetzt inkl. `tabs.js`): Die Tablist des Datenschutz-Centers wird über `shared.ui.Tabs` (`shared/tabs`, im Template vor `main.js` geladen) bedient; Klick, ArrowLeft/Right/Home/End, `aria-selected`/Roving-Tabindex, Panel-Umschaltung über `aria-controls` und die serverseitig gerenderte Initialwahl bleiben unverändert. Tote Admin-Grant-Warnungs-CSS-Blöcke mit Fremdpräfixen (`.adr-`/`.recr-`/`.bq-admin-grant-warning` inkl. `summary`/`__details`-Varianten) aus `css/style.css` entfernt; das Warn-Icon wird ausschließlich durch `shared/overlay.js` (`.flz-shared-warn-trigger`) gestaltet.
- min-version auf Nextcloud 33 angehoben: NC 29–32 sind offiziell EOL (25.11.2026); der RC-Kompatibilitätsgate zeigte auf NC 29 eine nicht vorhandene private API (`AppManager::getEnabledApps()`).
- L10N-Migration (ZM-06): sichtbare Texte über Nextcloud-l10n (deutsche Quelltexte, Kataloge `l10n/en.*` + `l10n/en_GB.*`), inkl. `tests/Ui/L10nCatalogContractTest.php` und `docs/l10n-inventory.md`.

- Die Gruppenauswahl der Datenschutzrechte konsumiert ausschließlich den
  aktivierten öffentlichen V1-Vertrag von `flz_organization`. Fehlende,
  inkompatible, ungültige und fehlerhafte Provider liefern keine
  Organisationsgruppen und werden nicht durch LocalBase ersetzt. Die
  app-eigene Standardgruppe `Datenschutzbeauftragte` bleibt unabhängig nutzbar.
- Providerfehler werden ausschließlich mit technischer Fehlerklasse
  protokolliert; der neue Consumer ist durch Allow-/Deny-Verhaltenstests und
  eine echte, rein lesende DDEV-Providerprobe abgesichert.
- Die native Aktivierungsprüfung des Organisationsproviders unterstützt auch
  die deklarierte Nextcloud-29–31-API. Der Regressionstest prüft die ältere
  und die aktuelle API-Form einschließlich deaktivierter und fehlerhafter
  Provider; er ersetzt keine vollständige Laufzeitmatrix dieser Versionen.
- JavaScript-VM-Smokes verknüpfen ihre Ausführung mit dem absoluten Pfad der
  jeweils gelesenen Quelldatei, damit die Coverage-Messung sie korrekt zuordnet.
- Isolierte V2-Runtime-Abnahme auf Nextcloud 34.0.2 und PostgreSQL 16
  abgeschlossen: Fresh Install und Reinstall, Provider-Discovery,
  Aktivierungsgrenzen, echte DELETE-Transaktionen, Holds,
  Background-Job-Wiederanlauf und Idempotenz, Nebenläufigkeit, Rollback vor
  Commit sowie Restore-Quarantäne sind grün. Ein historischer V2-Upgradepfad
  bleibt mangels autoritativem Vorzustand im Entwicklungsprojekt ausdrücklich
  nicht behauptet; der kanonische Reinstall ist nachgewiesen.
- Fachliche Datenschutzrechte von Organigrammgruppen getrennt: acht
  serverseitig geprüfte Einzelrechte besitzen jeweils
  `Datenschutzbeauftragte` als Default und können im geschützten
  Einstellungstab über Organigramm-Auswahlmenüs separat zugeordnet werden.
  Verwaltung und Lesen der temporären Adminfreigabehistorie sind unabhängig;
  native Administration behält ausschließlich die technische
  Retention-Aktivierung und erhält keinen fachlichen Vollzugriff.
- Den sessiongebundenen Art.-15-Self-Service aus dem App-Menü in den nativen
  persönlichen Nextcloud-Abschnitt `Datenschutz` verschoben. Fachliche
  Datenschutzsteuerung, technischer Betrieb und REVIEW bleiben im App-Menü
  als semantisch getrennte, tastatur- und responsive nutzbare Bereiche; die
  bestehenden serverseitigen Allow-/Deny-Grenzen bleiben unverändert.
- Technische App-Identität auf `flz_data_protection` und
  `OCA\\FlzDataProtection` umgestellt. App-eigene Tabellen und Indizes
  verwenden für den vereinbarten Fresh-Install-Neustart das Präfix `flz_dp`;
  die sichtbare Filzmann-Produktbezeichnung bleibt erhalten.
- Retention-Runtime repariert: der ausführbare Adminhistorien-Provider ist
  nun explizit an sein Repository gebunden, fehlgeschlagene Discovery-,
  Registrierungs- oder Ausführungsläufe werden datensparsam diagnostiziert
  und vom Background-Job nicht mehr als Erfolg quittiert. Die App-Version ist
  auf `0.1.5` erhöht, damit Installationen mit `0.1.4` die neuen additiven
  Retention-Migrationen als Upgrade erkennen.
- Öffentlichen V2-Ausführungsvertrag mit lazy Providerregistrierung,
  Versionsprüfung, festen DELETE-Policies, Hold-Prüfung und stündlicher
  Koordination ergänzt. Die Daten bleiben in der jeweils besitzenden App;
  Provider führen jeden Kandidaten atomar, nebenläufigkeitssicher und
  idempotent aus oder brechen fail-closed ab.
- Technische Retention-Aktivierung als standardmäßig deaktivierte,
  append-only Revision für native Nextcloud-Administration ergänzt. Sie
  verlangt aktuelle Backup- und Restore-Prüfzeitpunkte, maximal 365 Tage
  Backupaufbewahrung plus fünf Tage Puffer und aktiviert ausschließlich die
  empfohlenen P1Y-Buchungs- und P6M-Adminhistorien-Policies. Kundenlokale
  Rechtsquellen, Vereinbarungen, DPO-/BR-Bestätigungen und Evidenzen werden
  nicht abgefragt und blockieren die Ausführung nicht. Holds, ungültige oder
  abgelaufene technische Zustände und inkompatible Provider blockieren weiter.
- Neutralen öffentlichen V1-Risikoscope-Vertrag ergänzt. Kundenlokale
  Policy-, Evidenz- und Gültigkeitswerte bleiben private,
  DPO-geschützte, app-eigene DB-Revisionen; ein eindeutiger Schlüssel aus
  Scope und Revision weist konkurrierende Schreibvorgänge atomar ab. Consumer erhalten nur einen
  versionsgeprüften neutralen Freigabestatus. Fehlende, deaktivierte,
  zukünftige, abgelaufene, beschädigte und inkompatible Zustände sperren ohne
  Nebenwirkung. Das Verbot von Leistungs- und Verhaltenskontrolle bleibt
  unveränderlich.
- Additive, revisionsgeführte optionale Instanzdokumentation für die
  geschlossenen deutschen Rechtsprofile ergänzt. Nur Konten mit dem
  zugehörigen app-lokalen Einzelrecht sehen und bearbeiten sie; unvollständige Eingaben
  erzeugen keine Revision, und jede
  spätere Änderung wird ausschließlich als neue, appseitig unveränderliche Revision
  angefügt. Diese Dokumentation erzeugt keinen Job- oder Löschpfad und ist
  ausdrücklich kein Gate der getrennten technischen Aktivierung.
  Das Rechteinventar führt die DPO-Capability explizit; eigene Revisionen
  werden subjectgebunden paginiert, und ihre separate Aufbewahrung bleibt als
  Datenschutzentscheidung offen.
- Die kanonische Nextcloud-Gruppe `Datenschutzbeauftragte` wird bei
  Installation beziehungsweise Upgrade idempotent über die native
  Gruppenverwaltung angelegt, ohne bestehende Gruppen oder Mitglieder zu ändern.
- Reale Nextcloud-34-Lifecycle-Matrix für Filzmann Raumplaner und Filzmann Urlaubsplanung ergänzt: alter LocalBase-Pilot, gemeinsames Update auf den Standalone-V1-Vertrag, deaktivierte und entfernte Privacy-App, Neuinstallation sowie vorwärtsversionierter Rollback sind grün; Provider-Discovery bleibt in jedem Zustand explizit.
- Öffentlichen V1-Retention-Previewvertrag um feste Bewertungszeitpunkte,
  opake seitenweise Fortsetzungen, isolierte Providerfehler und robuste
  Nachladezustände ergänzt; Filzmann Raumplaner und Filzmann Urlaubsplanung vom LocalBase-Pilot
  als eigenständige Consumer migriert.
- App-lokale Adminfreigabe aus der technischen Administration in den geschützten App-Einstieg
  verschoben und um rollenabhängige Eintrittsmeldung, Direktlink sowie
  Allow-, Deny- und Manipulationsnachweise ergänzt.
- Sechsmonats-Standard der eigenen Adminfreigabehistorie über das zugehörige
  app-lokale Einzelrecht versioniert konfigurierbar gemacht und als
  datenminimierte, rückwirkend vom tatsächlichen Ende berechnete
  `REVIEW`-Vorschau registriert; V1 besitzt weiterhin keinen Ausführungspfad.
- Dokumentations- und Steuerungsstruktur vereinheitlicht.
- Additiven öffentlichen V1-Processing-Metadata-Providervertrag, lazy Registry,
  Fehlerisolation, Contract-Test-Kit und app-eigenen schema-konformen Katalog
  für Art.-15-Aggregation und temporären Admin-Vollzugriff ergänzt.

## 0.1.1

- Bestehender Entwicklungsstand des Data Protection Center bei Einführung
  dieses Changelogs; der aktuelle Funktionsumfang steht in `README.md`.
