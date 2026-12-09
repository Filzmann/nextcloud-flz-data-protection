# Architektur – Data Protection Center

## Verantwortung

Das Data Protection Center ist die eigenständige Laufzeit-App für den
öffentlichen, versionierten Datenschutzprovidervertrag. Fachapps bleiben
Eigentümerinnen ihrer Daten und liefern ausschließlich kontrollierte
Projektionen. Datenschutzbeauftragte sind Business Owner des zentralen
Auskunfts-, Policy- und Adminfreigabedienstes. Die IKT-Administration
verantwortet nur Plattformbetrieb und Sicherung und erhält daraus keinen
fachlichen Datenzugriff.

Die Bedienoberfläche konsumiert zustandslose UI-Primitive (ARIA-Tablist über
`shared.ui.Tabs`, Overlay/Warn-Trigger) ausschließlich aus dem app-lokal
gebündelten flz_shared-Browser-Paket (`js/shared`, Paket 0.4.0, Lock in
`js/shared/flz-shared.lock.json`). Sichtbare Bedienung, Tastaturverhalten und
serverseitig gerenderte Initialzustände bleiben dabei unverändert; App-CSS
enthält keine fachfremden Präfixe mehr.

### Produktgrenze: kein VVT-/DSFA-/Incident-Modul

Produktentscheidung (festgehalten 2026-12-06): Das Data Protection Center
entwickelt kein Verzeichnis von Verarbeitungstätigkeiten (VVT), keine
Datenschutz-Folgenabschätzung (DSFA) und kein Incident-Management-Modul. Der
DSMS-Markt ist dicht besetzt (KMU-Kernmodule ca. 2.000–12.000 EUR/Jahr), und
bestehende Nextcloud-Apps ersetzen kein VVT/DSFA. Der Produktumfang bleibt auf
providerbasierte Datenauskunft (Art. 15), Berechtigungs-Audit (Consumer der
Berechtigungsmatrix), Admin-Freigabe/Audit und Retention-Koordination
begrenzt.

## Governance (Entscheidung Simon, 2026-12-06)

Die offenen Governance-Fragen aus ADR 0002 („Nicht entschieden") sind geklärt:

- **Maintainer-Kreis:** Simon Beyer / Filzmann Software ist alleiniger
  Maintainer. Lizenz bleibt AGPL; Veröffentlichung im Nextcloud App Store
  bleibt Gratis-Distributionskanal, Monetarisierung ausschließlich über
  Dienstleistungen (analog Suite-Entscheidung 2026-11-29).
- **Minimale NC-Version:** NC 33. Der deklarierte Supportbereich ist
  NC 33–35; `min-version` wird nicht automatisch angehoben, `max-version`
  nur nach bestandener Kompatibilitätsprüfung (Skill
  `verify-nextcloud-future-compatibility`).
- **OCP-Upstream des öffentlichen V1-Vertrags:** Der Vertrag
  `OCA\FlzDataProtection\PublicApi\V1` bleibt app-eigener öffentlicher
  Vertrag. Ein Upstream in OCP wird nicht aktiv betrieben; ein API-Review
  mit dem Nextcloud-Team wird erst im Zuge einer Store-Publikation
  angestrebt. Bis dahin bleibt der Vertrag versioniert und additive
  erweiterbar (bestehende Routen/Felder bleiben kompatibel).

## Providergrenze

- Die Registry entdeckt aktivierte, kompatible Provider über den öffentlichen
  Vertrag; fehlende oder fehlerhafte Provider bleiben sichtbar.
- Die zentrale App liest niemals Tabellen, Dateien, AppData, AppConfig oder
  interne Klassen einer Fachapp direkt.
- Self-Service erzeugt den Subject-Bezug `nextcloud-user` ausschließlich aus
  der authentifizierten Session.
- Providerfehler werden isoliert und dürfen einen Teilbericht nicht als
  vollständige Instanzauskunft erscheinen lassen.
- Der additive öffentliche V1-`ProcessingMetadataProvider` liefert pro App
  ausschließlich deren app-eigenen Katalog. Descriptor- und Katalog-App-ID
  müssen übereinstimmen; inkompatible, doppelte oder fehlerhafte Provider
  werden isoliert abgewiesen. Der Vertrag enthält keine personenbezogenen
  Laufzeitdaten und erweitert den bestehenden `PersonalDataProvider` nicht.

### Öffentlicher Risikoscope-Vertrag V1

Das Datenschutz-Center besitzt zusätzlich den neutralen öffentlichen
`ScopeAuthorizationQueryEvent` V1 für ausdrücklich risikoreiche Funktionen.
Normale Fachfunktionen hängen nicht von diesem Vertrag ab. Eine Fachapp fragt
nur ihre eigene App-ID, eine geschlossene Scope-ID und die erwartete
Vertragsversion ab. Die Antwort enthält ausschließlich den neutralen Zustand
`authorized`, `denied`, `incompatible` oder `unanswered`; Policyrevision,
Evidenzreferenz, Wirksamkeitszeitraum, DPO-Bestätigung und andere
Kundeninformationen verlassen das Datenschutz-Center nicht.

Der erste und derzeit einzige Scope ist
`flzrooms.secretariat_foreign_booking_intervention` mit `flzrooms` als einzigem
Consumer. Fehlende, deaktivierte, noch nicht wirksame, abgelaufene,
beschädigte oder versionsinkompatible Konfigurationen bleiben fail-closed.
Ein aktiver Scope ersetzt weder Fachrolle noch Objektprüfung, Begründung,
Audit oder Benachrichtigung der Fachapp. Er eröffnet insbesondere keinen
allgemeinen Auswertungs- oder Fremddatenzugriff.

Die kundenlokale Konfiguration liegt ausschließlich in der app-eigenen
Tabelle `flz_dp_risk_scope_auth` und wird additiv als revisionsgesicherte
Historie gespeichert. Der eindeutige Datenbankschlüssel aus Scope und
Revision macht den Append atomar: Bei zwei Schreibvorgängen auf derselben
Ausgangsrevision gewinnt genau einer, der andere wird als Konflikt abgewiesen.
Vorhandene Revisionen besitzen keinen Update- oder Löschpfad. Das auslieferbare
Paket enthält keine Kunden-, Vereinbarungs-, Rechtsgrundlagen- oder
DPO-Werte. Ausschließlich Konten mit dem app-lokalen Einzelrecht
`risk-scope.configure` dürfen über die CSRF-geschützte API
`/api/v1/risk-scope-authorizations` eine Revision mit Policy- und
Evidenzreferenz, Wirksamkeitsbeginn, Ablaufzeitpunkt und ausdrücklicher
DPO-Bestätigung anlegen. Policy- und Evidenzreferenzen sind opake,
personenfreie Kennungen und keine Freitextfelder. Die öffentliche
Entscheidung projiziert davon nur das Boolean-Ergebnis. Das Verbot von
Leistungs- und Verhaltenskontrolle ist
eine nicht konfigurierbare Produktgrenze; entsprechende Kennzahlen, Exporte,
Rankings oder Zweckwechsel sind kein Scope.

Die Tabelle wird additiv ab Version `0.1.4` angelegt. Der zuvor untersuchte
AppConfig-Entwurf war kein veröffentlichter oder zu erhaltender Stand; deshalb
gibt es keinen AppConfig-Import und keine destruktive Datenmigration. Ein
Code-Rollback lässt die ungenutzte Tabelle bestehen. Fehlt der kompatible
Provider nach einem Rollback, bleiben Consumer fail-closed.

### Öffentliche Capability

Die App veröffentlicht die native Nextcloud-Capability
`flz_data_protection` mit dem Vertrag
`['available' => true, 'dpo_configured' => bool]`. `dpo_configured` ist genau
dann `true`, wenn mindestens eine bestätigte Datenschutzrollen-Autorisierung
(`dpo_confirmed = true`) in der Tabelle `flz_dp_risk_scope_auth` existiert.
Fachapps dürfen das Temp-Admin-Overlay nur bei `available && dpo_configured`
anzeigen (Verweis auf ADR 0004 zum app-lokalen temporären Admin-Vollzugriff im
Parent `docs/architecture-decisions/0004`); ohne Capability-Eintrag gilt
`dpo_configured` als `false`.

## Processing-Metadaten

Der kanonische app-eigene Katalog liegt unter
`resources/privacy-processing.json`. Er beschreibt derzeit die Verarbeitungen
`article_15_aggregation` und `temporary_admin_full_access`. Bekannte Zwecke
und technische Schutzgrenzen stammen aus der bestehenden App-Architektur;
noch offene Rechtsgrundlagen, fachliche Verantwortlichkeiten sowie weitere
noch nicht entschiedene Datenschutz- und Betriebsfragen sind strukturiert als
`PRIVACY-DECISION-REQUIRED` ausgewiesen. Die Risikoscope-Konfiguration führt
keine Personenkennung oder sonstige personenbezogene Laufzeitklasse; eine
spätere Akteurs- oder Freigabeauditierung mit Personenbezug müsste den Katalog
und den app-eigenen `PersonalDataProvider` im selben Auftrag erweitern.

Die zentrale administrative Auskunft ist ausschließlich der kanonischen
Nextcloud-Gruppe `Datenschutzbeauftragte` zugänglich. Nativer Adminstatus und
eine temporäre fachliche Adminfreigabe ersetzen diese Mitgliedschaft nicht.
Der sessiongebundene Self-Service der betroffenen Person bleibt davon
getrennt und ist ausschließlich im persönlichen Nextcloud-Einstellungsbereich
`Datenschutz` eingebunden. Der App-Einstieg enthält keine persönliche
Art.-15-Auskunft; fachliche Datenschutzsteuerung, technischer Betrieb und
REVIEW bleiben dort als getrennte Bereiche mit ihren jeweiligen
serverseitigen Rollenprüfungen.

Die öffentliche Registry liest Kataloge ausschließlich über registrierte
Provider. Sie durchsucht weder andere App-Verzeichnisse noch fremde Tabellen,
Dateien oder Konfigurationen. Root bleibt Eigentümer des gemeinsamen Schemas;
die App besitzt ihren fachlichen Katalog und die Runtime-DTOs ihres
öffentlichen Providervertrags.

## Persistenz, Rechte und Retention

Berichtsinhalte werden nicht zentral persistiert. App-lokal gespeichert
werden sicherheitsrelevante Adminfreigaben, Policy- und technische
Aktivierungsrevisionen sowie optionale, davon getrennte
Kundendokumentation. Das Datenschutz-Center besitzt keine fremden Daten und
keine globale Beschäftigten-Lifecycle-Hoheit. Es koordiniert ausschließlich
öffentliche Provider; jede datenbesitzende App prüft und löscht ihre eigenen
Datensätze.

Jede Vorschau entdeckt Provider lazy über den öffentlichen V1-Registry-Event
und fixiert den Bewertungszeitpunkt über alle Folgeseiten. Provider behalten
Datenzugriff und Cursorinterpretation; das Datenschutz-Center aggregiert nur
datenminimierte DTOs und opake Fortsetzungen. Fehlende, deaktivierte,
doppelte oder inkompatible Provider bleiben sichtbar beziehungsweise
unvollständig und werden niemals durch direkten Tabellen-, Datei-, AppConfig-
oder Reflection-Zugriff ersetzt.

Fachliche Datenschutzkonfiguration einschließlich app-eigener
Aufbewahrungsfristen ist durch acht app-lokale Einzelrechte getrennt. REVIEW,
REVIEW-Rollenzuordnung, Rechts-/Backup-Profil, Risikoscopes,
Adminhistorien-Retention, Adminfreigabeverwaltung, Historienleserecht und
Verwaltung der Rechtematrix sind unabhängig zuweisbar. Alle acht Rechte
verwenden die dedizierte Nextcloud-Gruppe `Datenschutzbeauftragte` als
Standard. Die Rechtematrix akzeptiert ausschließlich vorhandene Gruppen aus
dem aktuellen Organigrammvertrag; beliebige Freitexte oder fachfremde native
Gruppen werden abgewiesen. Fehlt die Standardgruppe, legt eine
versionierte Migration sie bei frischer Installation beziehungsweise beim
nächsten Upgrade einer bereits aktivierten App idempotent über die native
Nextcloud-Gruppenverwaltung an. Vorhandene Gruppen und Mitgliedschaften
bleiben unverändert. Diese Gruppen-ID bleibt der kanonische Default; die nur für
Entwicklungsumgebungen verwendete Bezeichnung `privacy-officer` ist keine
Produktrolle. Native
Nextcloud-Administration bleibt für technische App-Verwaltung zuständig,
erteilt aber kein Recht zur fachlichen Datenschutzkonfiguration.

Eigentümer des optionalen Organigrammvertrags ist ausschließlich die
eigenständige Laufzeit-App `flz_organization`. Vor der öffentlichen
Serviceauflösung prüft der Consumer die native App-Aktivierung und den
V1-Vertrag `1.0`; nur gültige Snapshots liefern Rollen und Bereiche.
Fehlende, deaktivierte, inkompatible oder fehlerhafte Provider liefern keine
Organisationsgruppen. Die eigene Standardgruppe bleibt davon unabhängig;
LocalBase ist weder Provider noch Fallback. Es werden ausschließlich
Gruppenkennungen und Bezeichnungen projiziert, keine vollständige
Organisationsdefinition und keine personenbezogenen Mitgliedschaftsdaten.
Providerfehler enthalten im technischen Log nur Providerkennung und
Exceptionklasse.

Die app-lokale Freigabesteuerung folgt derselben harten Rollentrennung:
Ausschließlich Konten mit dem Einzelrecht `temporary-admin-access.manage`
dürfen einem aktuellen nativen Nextcloud-Administrationskonto einen
UID-genauen fachlichen Vollzugriff von höchstens 24 Stunden erteilen oder ihn
widerrufen. Dafür ist kein eigener nativer Adminstatus erforderlich. Die
Steuerung liegt im authentifizierten App-Einstieg und nicht im technischen
Nextcloud-Adminbereich. Ein natives Administrationskonto ohne aktive Freigabe
erhält dort eine zustandssichere Meldung; der Direktlink zur Steuerung
erscheint nur bei zusätzlichem Verwaltungsrecht.
Gewöhnliche und andere unberechtigte Konten erhalten weder diesen
administrativen Zustand noch den Link. API und fachlicher REVIEW-Zugriff
prüfen die jeweilige Rolle beziehungsweise Freigabe unabhängig von der UI
serverseitig und deny by default.

Änderungen einer Aufbewahrungsfrist gelten auch für bereits vorhandene Daten
und werden aus deren ursprünglichem fachlichem Trigger neu berechnet. Die
eigene Adminhistorien-Policy führt jede Konfiguration mit fortlaufender
Revision, Wirksamkeitszeitpunkt und Akteur und verweigert unberechtigte,
veraltete oder beschädigte Änderungen ohne Nebenwirkung. Sie bleibt mindestens
24 Monate auditierbar; Konten mit dem Einzelrecht
`admin-history-retention.configure` überprüfen die
Konfiguration mindestens jährlich. Bis zur ersten dokumentierten
Konfiguration oder Prüfung gilt der Review als fällig.

Die eigene Adminfreigabehistorie wird nach der empfohlenen Policy sechs Monate
ab ihrem tatsächlichen Ende vollständig gelöscht, ohne anonymisierten oder
statistischen Restbestand. Aktive Holds blockieren die Löschung. Nach einem
Restore wird der technische Schutzstand erneut verifiziert, die Frist aus dem
ursprünglichen Ende neu bewertet und niemals eine fachliche Freigabe
reaktiviert.

V1 bleibt der read-only Vorschauvertrag und besitzt keine `execute()`-Methode.
Der getrennte öffentliche V2-Vertrag registriert DELETE-Provider lazy und
versionssicher. Der stündliche Koordinator berücksichtigt nur die in der
technischen Aktivierungsrevision fest zugelassenen Policies. Provider prüfen
Kandidat, Token, Policyversion, Fälligkeit und Hold unmittelbar vor der
Löschung erneut und führen die Änderung innerhalb ihrer eigenen
Transaktionsgrenze aus. Fehler, unbekannte Zustände, Versionskonflikte und
inkompatible Provider stoppen fail-closed; das Center greift niemals direkt
auf fremde Tabellen, Dateien oder App-Speicher zu.

## DP-07-Ausführungspilot V2

### Status, Aktivierung und Verantwortungsgrenze

Der V2-Pilot ist implementiert, aber noch nicht auf der unterstützten realen
Datenbank- und Nextcloud-Runtime vollständig abgenommen. Er startet nach einer
Installation oder einem Upgrade deaktiviert. Nur ein aktuelles natives
Nextcloud-Administrationskonto darf ihn über die CSRF-geschützte technische
Konfiguration aktivieren oder wieder deaktivieren. Jede Änderung erzeugt eine
neue, revisionsgesicherte Zeile; eine konkurrierend veraltete Revision wird
ohne Nebenwirkung abgewiesen.

Diese technische Aktivierung ist von fachlicher Datenschutzkonfiguration
getrennt. Sie verlangt und speichert weder Rechtsgrundlage noch Betriebs- oder
Dienstvereinbarung, DPO-/Betriebsratsbestätigung, Kunden- oder
Evidenzreferenz. Solche Entscheidungen und Nachweise verantwortet jeder
Betreiber außerhalb des Produktpakets. Ihr Fehlen blockiert den technischen
DELETE-Pfad nicht. Eine vorhandene optionale DPO-Profilhistorie bleibt eine
getrennte Dokumentation und wird vom V2-Koordinator weder gelesen noch als
Freigabe interpretiert.

Die Aktivierung lässt ausschließlich die fest im Produkt vorgeschlagenen
Pilot-Policies zu:

- `flz_data_protection:temporary_admin_access_history_delete` mit `P6M`
  ab tatsächlichem Ende der Freigabe;
- `flzrooms:temporary_admin_access_history_delete` mit `P6M` ab tatsächlichem
  Ende der Freigabe;
- `flzrooms:room_booking_delete` mit `P1Y` ab Buchungsende.

Die Vorschläge sind keine kundenlokale Rechts- oder Beteiligungsentscheidung.
Es gibt keine benutzerbedienbare Einzellöschung und keine Auswahl einzelner
Personen oder Datensätze durch native Administration. Die tatsächliche
Ausführung erfolgt ausschließlich durch den Hintergrundjob unter technischer
Systemidentität.

### Technische Fail-closed-Gates

Eine fehlende, deaktivierte, unbekannte, beschädigte, künftig datierte,
veraltete oder konkurrierend überholte Aktivierungsrevision ergibt `REVIEW`
und keine Löschung. Dasselbe gilt bei abweichendem Policy-Scope, unbekannter
oder inkompatibler Provider-/Vertragsversion, ungültigem oder geändertem
Kandidaten, fehlender Fälligkeit, aktiver Sperre, Integritätskonflikt oder
nicht atomar ausführbarer Löschung.

Zur Aktivierung gehören ausschließlich technische Betriebswerte:

- reguläre Backup-Aufbewahrung von 1 bis 365 ganzen Kalendertagen;
- technischer Puffer von 0 bis 5 ganzen Kalendertagen, insgesamt höchstens
  370 Tage;
- bereits vergangene Zeitpunkte der letzten Backup- und Restore-Prüfung;
- ein zukünftiger nächster Prüftermin, der nach beiden Prüfzeitpunkten liegt
  und spätestens ein Jahr nach der Aktivierungsrevision fällig ist.

Zukünftige Prüfzeitpunkte, ein fälliger oder logisch widersprüchlicher
Prüftermin und Werte außerhalb dieser Grenzen blockieren fail-closed. Die App
prüft damit Konsistenz und Aktualität der technischen Betreiberangabe; sie
kann externe Sicherungsmedien nicht selbst untersuchen und behauptet keinen
vollständigen Entfall aus Backups.

### V1-/V2-Vertrag, Provider und Holds

V1 bleibt der read-only Vorschauvertrag und erhält keine `execute()`-Methode.
V2 registriert ausführende Provider lazy, versionsgeprüft und ohne direkten
Zugriff des Datenschutz-Centers auf fremde Tabellen, Dateien oder
Konfigurationen. Jede Datenowner-App ermittelt ihre Kandidaten, prüft Trigger,
Policyversion, Ausführungstoken, Fälligkeit und Hold unmittelbar vor der
Mutation erneut und löscht innerhalb ihrer eigenen Transaktionsgrenze. Ein
Fehler darf nicht als erfolgreiche Löschung protokolliert werden.

Ein Hold gilt nur für den konkret benannten Datensatz und die Policy. Er
enthält einen begrenzten Grundcode, eine opake Referenz und einen spätestens
nach 90 Tagen fälligen Prüftermin. Ein überfälliger Prüftermin hebt ihn niemals
automatisch auf. Nur die dafür autorisierte Datenschutzrolle der
Datenowner-App darf ihn setzen oder aufheben; eine kundenlokale
Betriebsratsbeteiligung wird nicht als Produktrolle hardcodiert.

Der Koordinator fixiert den Bewertungszeitpunkt. Provider müssen eine
veraltete Policyversion, einen veränderten Kandidaten, ein ungültiges Token,
einen zwischenzeitlich gesetzten Hold und konkurrierende Ausführung ohne
verbotene Nebenwirkung abweisen. Die wirksame Löschung und ihr minimaler
technischer Nachweis bilden eine atomare Datensatzgrenze; gelöschte UIDs,
Fachinhalte und personenbeziehbare Reststatistiken werden nicht als zentraler
Nachweis gespeichert.

### Backup, Restore und offene Runtime-Abnahme

Mit dem Commit ist die Löschung im aktiven Nextcloud-System wirksam. Ein
Backup kann den zuvor enthaltenen Datensatz bis zum Ende der technisch
konfigurierten Aufbewahrung von höchstens 365 plus 5 Tagen enthalten. Nach
einem Restore werden ursprünglicher Trigger, aktuelle Policy, Holds,
Providerkompatibilität und technische Aktivierung erneut bewertet. Eine
wiederhergestellte Adminfreigabe wird niemals reaktiviert; abgelaufene,
ungesperrte Daten werden wieder zur Löschung eingeplant. Unklarer oder
veralteter Restore-/Prüfstatus stoppt weitere DELETE-Läufe.

Die lokalen Unit- und Contract-Tests ersetzen nicht die noch offene
Runtime-Abnahme. **Teilnachweis 2026-12-08 (MariaDB 10.11 / NC 35.0.3.2,
`tests/retention-v2-ddev-smoke.sh`):** echte Datenbanktransaktion mit Commit,
Hold blockiert die Löschung, Wiederholung ohne Lost Update (stale),
manipulierter Ausführungs-Token wird abgelehnt, Koordinator ohne technische
Aktivierung fail-closed (`blocked`). Dabei wurden benannte Parameter in
INSERT-VALUES (MariaDB-inkompatibel) in vier Repositories auf positionale
Parameter umgestellt. **Teilnachweis 2026-12-09 (MariaDB 10.11 / NC 35.0.3.2,
erweiterter Smoke):** Restore-Quarantäne — simulierter Backup-Restore des
gelöschten Admin-Grants: die wiederhergestellte Freigabe wird nicht
reaktiviert (`activeFor` liefert `null`), der Datensatz wird erneut als
Kandidat geplant und in eigener Transaktion erneut gelöscht; außerdem
Blocker-Nachweis: technische Aktivierung mit überfälliger
`verification_due_at` erzeugt `technical_verification_due`,
`executionAvailable` bleibt `false`, Koordinator fail-closed (`blocked`).
Synthetische Daten aufgeräumt (0 Restzeilen). Vor einem Releaseurteil sind mindestens frische Installation
beziehungsweise der nach der Entwicklungsphasenregel erforderliche Reinstall,
Upgrade, reale Migration, Job-Wiederanlauf, echte Datenbanktransaktion,
Nebenläufigkeit, Rollback vor Commit, Provider-/Consumer-Kombination und
Restore-Quarantäne auf der unterstützten Datenbankmatrix nachzuweisen. Bis
diese Nachweise vorliegen, ist der Pilot nicht als releasefertig oder
vollständig runtimeverifiziert zu bezeichnen.
