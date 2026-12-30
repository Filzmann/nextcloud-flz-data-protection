# Manuelle Abnahme – Data Protection Center

Dieses Formular dokumentiert ausschließlich wiederholbare manuelle Prüfungen.
Es ist keine Produktivfreigabe und enthält keine echten Auskunftsdaten.

## Umgebung

- Datum:
- Nextcloud-Version:
- App-Version und Commit:
- Prüfer*in:

## Kernablauf

- [ ] Der persönliche Nextcloud-Einstieg `Datenschutz` zeigt den Art.-15-
      Self-Service und bindet ausschließlich das angemeldete Konto.
- [ ] Der direkte App-Einstieg zeigt keine persönliche Art.-15-Auskunft;
      gewöhnliche Konten erhalten dort keine fachlichen Steuerelemente.
- [ ] Fehlende, inkompatible und fehlerhafte Provider werden sichtbar ausgewiesen.
- [ ] Teilberichte werden nicht als vollständig bezeichnet.
- [ ] Fresh Install und Upgrade einer bereits aktivierten App legen eine fehlende
      Gruppe `Datenschutzbeauftragte` an; eine vorhandene Gruppe und ihre
      Mitgliedschaften bleiben unverändert.
- [ ] Ein Konto mit `temporary-admin-access.manage` ohne nativen Adminstatus kann
      die app-lokale Freigabesteuerung öffnen, einem bestätigten Admin für
      höchstens 24 Stunden freigeben und widerrufen.
- [ ] Ein nativer Admin ohne fachliche Einzelrechte kann
      weder Freigaben noch Historie verwalten und erhält ohne aktive Freigabe
      nur die sichere Eintrittsmeldung ohne Direktlink.
- [ ] Ein Konto mit beiden Rollen erhält in der Eintrittsmeldung den
      Direktlink; gewöhnliche Konten sehen weder Meldung noch Link.
- [ ] Unbekannte Zielkonten, Laufzeiten über 24 Stunden und manipulierte
      Widerrufe bleiben ohne Freigabe- oder Historienmutation.
- [ ] Retention-Preview verändert keine Daten.
- [ ] Retention-Folgeseiten behalten den ursprünglichen Bewertungszeitpunkt,
      ersetzen veraltete Leer-/Teilstatusanzeigen und enthalten keine UIDs
      oder freien Fachtexte.
- [ ] Installiert/aktiv, deaktiviert, fehlend, inkompatibel, Update,
      Deinstallation/Neuinstallation und Rollback wurden für jeden migrierten
      Consumer im freigegebenen Lifecycle-Harness geprüft.
- [ ] REVIEW und Einstellungen sind als semantische Tabs vollständig per Tastatur
      erreichbar und besitzen einen sichtbaren Fokus.
- [ ] Das Verwaltungsrecht für temporäre Adminfreigaben funktioniert ohne
      Historienleserecht; ein reines Historienleserecht zeigt keine
      Widerrufsaktion.
- [ ] Alle acht fachlichen Rechte starten mit `Datenschutzbeauftragte` und
      lassen sich einzeln ausschließlich über Auswahlmenüs auf vorhandene
      Organigrammgruppen umstellen. Fehlerhafte oder fachfremde Gruppenwerte
      werden serverseitig ohne Teiländerung abgewiesen.
- [ ] Die technische Retention-Aktivierung bleibt ausschließlich im nativen
      Nextcloud-Adminbereich und ist für fachlich Berechtigte ohne nativen
      Adminstatus nicht erreichbar.
- [ ] Persönliche Einstellung und App-Bereiche funktionieren bei kleinen
      Viewports ohne horizontalen Seitenüberlauf; breite Tabellen scrollen
      nur in ihrem inneren Wrapper und der App-Root vertikal.

## Ergebnis

- Ergebnis:
- Abweichungen und reproduzierbare Schritte:
- Belege ohne Echtdaten:

## Vorbereitung

### Automatisierter Organisationsconsumer-Nachweis

Der neue `flz_organization`-Consumer wurde mit einem zunächst fehlgeschlagenen
fokussierten Test (`php -d auto_prepend_file=tests/bootstrap.php
tests/unit/OrganizationSnapshotSourceTest.php`, Exit 255) und anschließend
grünen Tests abgesichert. Die Tests prüfen aktive, fehlende, inkompatible,
ungültige, nicht auflösbare und fehlerhafte Provider sowie datensparsames
Logging; LocalBase liefert keine Ersatzrechte.

Der zusätzliche Kompatibilitätstest reproduzierte zuerst auf der
Nextcloud-29–31-API-Form einen fehlenden Organisationssnapshot (Exit 255).
Nach der Korrektur verwendet der Consumer auf diesen Versionen die native
instanzweite Prüfung `isInstalled`, ab Nextcloud 32 `isEnabledForAnyone`.
Beide API-Formen sowie deaktivierte und fehlerhafte Aktivierungsprüfungen
werden mit ausbleibender Providerauflösung im verweigerten Fall geprüft
(Exit 0). Dies ist kein vollständiger Nextcloud-29–31-Laufzeit-,
Provider-Lifecycle- oder Browsernachweis.

Die frühere bereits implementierte Aufteilung der acht Datenschutzrechte
wurde bei dieser Übernahme durch die vorhandenen Allow-/Deny-,
Manipulations- und UI-Verhaltenstests charakterisiert. Ihre ursprüngliche
zeitliche Red–Green-Reihenfolge ist nicht mehr belegbar und wird als
begründete Abweichung der übernommenen Nextcloud-Integration ausgewiesen.
Diese Charakterisierung behauptet keine rückwirkende TDD-Konformität.

Die rein lesende Probe wird aus dem Parent-Verzeichnis `nextcloud-dev`
ausgeführt:

```sh
bash ../flz_data_protection/tests/organization-runtime-probe.sh
```

Die lokale DDEV-Probe bestätigte den echten V1-Service mit gültigem Snapshot,
20 Rollen und drei Bereichen. Sie prüft Containerauflösung und Projektion,
keinen vollständigen Installations-/Deaktivierungs-/Reinstall-Lifecycle und
keine Browser- oder HTTP-CSRF-End-to-End-Bedienung. Diese Nachweise bleiben
vor einer entsprechenden Releaseaussage separat erforderlich.

Vor der manuellen Abnahme die vorgesehenen lokalen Prüfungen ausführen und ihre
Ergebnisse zusammen mit dem geprüften Commit im Ergebnisfeld dokumentieren.
Die Vorprüfung ersetzt weder die manuelle Bedien- und Integrationsprüfung noch
eine produktive Retention-Entscheidung.

## Bedienungsregression (Release-Gate)

Verbindliches Prinzip ab 2026-12-04: „Was funktioniert, darf bleiben“. Vor
jedem Release ist eine nachvollziehbare Auswirkungsanalyse des erlernten
Bedienablaufs zu dokumentieren; unbegründete Bedienungsregressionen oder
fehlende verpflichtende Nachweise blockieren die reguläre Freigabe. Details
stehen im lokalen Skill `work-in-nextcloud-app` (Abschnitt „UI and
accessibility contract“).

Dokumentierter Referenzstand bei Einführung (2026-12-04): kein freigegebener Tag vorhanden; Entwicklungsreferenzstand `9203670` (HEAD), Nextcloud 35.0.3 (lokale DDEV-Runtime) – als Entwicklungsstand, nicht als freigegeben, kennzeichnen.

Automatisierter semantischer Browser-Smoke (lokales DDEV, synthetischer Testnutzer `flz-smoke`, 2026-12-04, Stand `9203670`, Nextcloud 35.0.3, synthetische Daten, keine Pixelvergleiche): BESTANDEN – HTTP 200; App-Root sichtbar, Bezeichnung „Datenschutz-Center“ korrekt. Flow: `tests/js/browser-ddev-smoke.mjs` über `scripts/browser-ddev-smoke.sh` (Parent).

| Feld | Eintrag |
|---|---|
| Referenzstand (Release/Tag/Commit) | |
| Plattformversion (Nextcloud) | |
| Referenzstand freigegeben? | [ ] ja [ ] nein – dann eindeutig als Entwicklungsreferenzstand kennzeichnen, nicht als freigegeben ausgeben |
| Betroffene Rollen | |
| Betroffene Kernabläufe | |


Kernabläufe anhand stabiler semantischer Merkmale prüfen: notwendige Aktionen
auffindbar, Bezeichnungen und Reihenfolge nachvollziehbar, Navigation und
Kernabläufe erhalten, Berechtigungsgrenzen korrekt; bei relevanter Änderung
zusätzlich Tastatur/Fokus, responsive Ansicht, Fehlersituationen und fachliche
Standardwerte. Visuelle Vergleiche nur mit synthetischen Testdaten und nach
bewusster Prüfung. Ergebnis je Kernablauf dokumentieren (bestanden /
fehlgeschlagen / nicht geprüft / nicht betroffen mit Begründung); die
projektspezifischen Statusbegriffe dieses Formulars haben Vorrang.

| ID | Kernablauf | Geprüfte semantische Merkmale | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|
| R1 | Der persönliche Nextcloud-Einstieg `Datenschutz` zeigt den Art.-15- | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R2 | Der direkte App-Einstieg zeigt keine persönliche Art.-15-Auskunft; | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R3 | Fehlende, inkompatible und fehlerhafte Provider werden sichtbar ausgewiesen. | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R4 | Teilberichte werden nicht als vollständig bezeichnet. | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R5 | Fresh Install und Upgrade einer bereits aktivierten App legen eine fehlende | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |
| R6 | Ein Konto mit `temporary-admin-access.manage` ohne nativen Adminstatus kann | | [ ] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | |

## DDEV-Abnahmelauf 2026-12-19 (maschinell prüfbarer Anteil)

Maschinell geprüft in diesem Lauf (DDEV `nextcloud-dev`, Nextcloud 35.0.3.2, `occ status`: maintenance false, needsDbUpgrade false):

- App ist enabled (`occ config:app:get flz_data_protection enabled` = yes).
- PHP-Suite `php tests/run.php`: OK. JS-Suite `node tests/run-js.mjs`: OK.
- Browser (headless Chrome, synthetischer Account `brwcheck`): `GET /index.php/apps/flz_data_protection/` → HTTP 200, App-Root vorhanden; keine JS-Konsolenfehler außer den umgebungsbedingten Theming-Favicon-500ern (appdata-Theming in DDEV nicht schreibbar) und fachlich erwarteten 403s (fehlende Berechtigung des synthetischen Accounts).

- `tests/retention-v2-ddev-smoke.sh` (aus nextcloud-dev-Root): OK (Hold/Quarantine/Stale-Verifizierung bestanden).


Manuelle Browser-Feinschritte (Tastatur/Fokus im Detail, reale Smartphone-Ansicht) bleiben außerhalb dieses Laufs und sind — soweit nicht oben als bestanden belegt — als „nicht geprüft“ zu werten.

---

## Automatisierte Abnahme (DDEV)

Die oben aufgeführten Fälle werden – soweit automatisierbar – per DDEV abgenommen:

```bash
# im Parent-Workspace (br-nextcloud-apps), alle Apps:
bash scripts/check-manual-acceptance-ddev.sh
# nur diese App:
bash scripts/check-manual-acceptance-ddev.sh flz_data_protection
```

App-spezifische Prüfschritte liegen in `tests/acceptance-ddev.cases.sh` dieser App
(`handle_case <ID> ...`, Rückgabe 0 = automatisiert bestanden, 2 = manuell).
Rein fachliche UI-/API-Flows (Anlegen/Bearbeiten/Löschen von Fachobjekten,
Berechtigungsworkflows mit mehreren Akteuren) bleiben manuelle Abnahmefälle;
der Lauf weist sie als „manuell ausstehend" aus und schlägt nur bei echten
Fehlern (FAIL) fehl. Synthetische Akzeptanz-Konten (`flz-accept-*`) werden
vor dem Lauf angelegt und danach entfernt.
