# Roadmap – Datenschutz-Center

Diese Datei enthält ausschließlich offene Arbeit, zurückgestellte Vorhaben
und Freigabegates. Der aktuelle Funktionsumfang steht in `README.md`,
erledigte Änderungen in `CHANGELOG.md` und geltende Architektur in
`docs/architecture.md`.

## Fachliche Weiterentwicklung 2026-12-28 (beauftragt Simon)

### FLZ-DP-DPO-FIRSTSTART – DPO-Erststart-Ansicht mit Spawn-Fallback

- Auftrag: Beim Erststart dieser App wird die Rolle des Datenschutzbeauftragten
  eingerichtet, sofern keine vergleichbare Rolle gewählt wurde; dafür eigene
  First-Start-Ansicht.
- Designentscheidungen (abgestimmt mit flz_permission_matrix, siehe dort
  BPM-DPO-FIRSTSTART): kanonische Gruppe `Datenschutzbeauftragte` (hier
  bereits per Migration angelegt, sonst per flz_shared
  `GroupProvisioningService::ensureGroups` gespawnt); app-lokale Pinne
  `AppConfig dpo_group`; Dialog: vorhandene Gruppe wählen ODER kanonische
  Gruppe spawnen ODER „Später einrichten“; admin-only Seite, Umleitung von
  `page#index` für native Admins bis `first_start_done=1`, Schreibendpunkte
  CSRF-geschützt + Admin-Check + Audit.

## Nextcloud compatibility gate

### FLZ-DP-NC-COMPAT – RC-Kompatibilität und Zukunftsobergrenze nachweisen

Erledigt 2026-12-07 (portfolioweiter RC-Gate, RC=0 2026-12-07T21:30:46Z): fresh
NC 33.0.11/34.0.6/35.0.3/36-master + Upgrades 33→34, 34→35, 35→36, alle Stages
grün, alle 18 Apps; diese App gepinnt auf `c370f87` (= aktuelles HEAD).
Evidence `br-compat-gate/work/evidence-rc-20261208/` (Manifest
mit gepinnten Commits), Gate-Log `work/gate-pm-20261208.log`. Deklarierte Range
33–35 vollständig nachgewiesen; NC36-master grün als Zukunftsobergrenze
(`max-version` bleibt 35). Erneuter lückenloser Nachweis beim nächsten
veröffentlichungsfähigen RC.

Die `min-version` muss beim Release Candidate die aktuelle, autoritativ
ermittelte openDesk-Nextcloud-Hauptversion abdecken. Erst beim Erstellen eines
veröffentlichungsfähigen RC wird jeder deklarierte Major lückenlos geprüft:
Fresh Install/Upgrade, DI, Provider-Discovery und Versionsverhandlung,
Self-Service, Retention-Vorschau, temporäres Admin-Audit, Assets und sichtbare
Oberfläche. `max-version` folgt ausschließlich der höchsten lückenlos
nachgewiesenen Major aus offiziellen, gepinnten Nextcloud-Git-Quellen; eine
offiziell benannte und testbare künftige Major (z. B. NC36) wird dabei geprüft.
Der regelmäßige Check der neuesten veröffentlichten Entwicklungsruntime ist
davon getrennt und ersetzt keinen RC-Nachweis. Fehlende, deaktivierte und
inkompatible Provider bleiben explizite Zustände statt verborgener
Kompatibilitätsbehauptungen.

## Next implementation gates

1. **Release gate – development cleanup:** before the next release, inventory
   all obsolete development `privacy-officer` groups, accounts, fixtures and
   configuration remnants. Safely remove every unused remnant rather than
   retaining legacy compatibility; the project is not productive and has no
   historical state to preserve. This is a separately authorized cleanup task:
   no deletion occurs through this roadmap entry.
2. Implement the decided lifecycle for technical activation revisions: retain
   them for 24 months after supersession, expose only the subject's own
   operator revisions through Art. 15 and add their automatic deletion without
   preserving person statistics. This is independent of provider-domain
   booking and admin-history deletion. **Umgesetzt 11.12.2026:** V2-Provider
   `RetentionRevisionHistoryExecutionProvider` (Policies
   `retention_execution_activation_revision_delete` und
   `retention_execution_profile_revision_delete`, P24M nach Supersession,
   Holds/Token/Transaktion, aktive neueste Revision nie Kandidat) inkl.
   Unit-Tests; in den empfohlenen Aktivierungs-Policies verankert.
3. Keep optional customer legal-profile documentation separate from technical
   activation. Before deleting that documentation history, decide its own
   retention, Art.-15, hold and backup treatment; it never blocks or enables
   V2 execution.

## Marktanalyse 2026-12-06 (Quelle: Parent docs/market-analysis/, siehe roadmap-empfehlungen.md, produkte/flz_data_protection.md, review-2026-12-06.md)

### MKT-DP-01 – ADR-0002-Governance klären

- Aufgabe: ADR-0002-Governance klären (Maintainer-Kreis, min. NC-Version, OCP-Upstream) — Voraussetzung für Store-Release und Vermarktung.
- Begründung: Die Governance-Klärung nach ADR 0002 ist explizite Vorbedingung für das Compliance-Bundle und jeden Store-Release (Parent `docs/market-analysis/roadmap-empfehlungen.md`, `docs/market-analysis/review-2026-12-06.md`).
- Status: geklärt 2026-12-06 (Entscheidung Simon) — Maintainer-Kreis Simon Beyer/Filzmann Software (AGPL, Store gratis, Monetarisierung über Dienstleistungen), min. NC-Version 33 (Supportbereich 33–35), kein aktiver OCP-Upstream des V1-Vertrags (API-Review erst bei Store-Publikation). Dokumentiert in `docs/architecture.md` Abschnitt „Governance". Verbleibend: Store-Release selbst (MKT-DP-02). Gate: Freigabe Simon.

### MKT-DP-02 – Store-Release, Retention-V2, Art.-15-Haftung

- Aufgabe: Store-Release nach Freigabe durch Simon; Retention-V2 (DP-09, löschend mit Holds/Restore-Quarantäne) ausrollen; Haftung für die Vollständigkeit der Art.-15-Auskunft klären.
- Begründung: Art.-15-Auskunft + Retention innerhalb der eigenen Nextcloud ohne Datenabfluss ist die unbesetzte NC-Lücke gegenüber externen DSMS (Parent `docs/market-analysis/produkte/flz_data_protection.md`, `docs/market-analysis/roadmap-empfehlungen.md`).
- Status: offen. Stand 28.12.2026: Zertifikats-PR #1573 **gemerged 2026-12-10T16:32:57Z** (mgallien). `flz_data_protection.crt` aus upstream master geholt (`~/.nextcloud/certificates/flz_data_protection.crt`, SHA-256 `69cf22c6f5c0562620f90e9df5566c29401381396dc7cbabe188fe5e7bf73542`) und verifiziert: CN=flz_data_protection, Issuer NC Code Signing Intermediate, gültig bis 2037-03-17, key↔cert-Pubkey-Match OK. Retention-V2: Runtime-Smoke auf MariaDB bestanden (Transaktion, Hold, Token/Stale, Koordinator fail-closed; `tests/retention-v2-ddev-smoke.sh`, plus Fix benannter INSERT-Parameter in 4 Repositories). Restore-Quarantäne 09.12.2026 auf MariaDB (DDEV, NC 35.0.3.2) nachgewiesen: simulierter Restore reaktiviert die Adminfreigabe nicht, der Datensatz wird erneut geplant und gelöscht; überfällige technische Verifikation (`technical_verification_due`) blockiert DELETE-Läufe fail-closed. **Umgesetzt 11.12.2026:** Löschpfad für abgelöste Aktivierungs- und Profilrevisionen (P24M nach Supersession) als V2-Provider implementiert und getestet (PR #15). **DB-Matrix abgeschlossen 11.12.2026 (DDEV nextcloud-dev, NC 35.0.3.2, freigegeben Simon):** V2-Retention-Smoke inkl. Restore-Quarantäne grün auf MariaDB 10.11, PostgreSQL 16.15 und SQLite3; dabei Fix PR #16 (`FOR UPDATE` plattformbewusst, SQLite-kompatibel). Evidence: `build/v2-retention-pgsql-20261211/`, `build/v2-retention-sqlite-20261211/` im Parent. Verbleibend: Store-Release (Freigabe Simon, vorerst zurückgehalten).
- Gate: Freigabe Simon

### MKT-DP-03 – Produktgrenze dokumentieren (kein VVT/DSFA/Incident-Modul)

- Aufgabe: Produktgrenze dokumentieren: kein VVT/DSFA/Incident-Modul entwickeln (DSMS-Markt dicht besetzt, KMU-Kernmodule 2.000–12.000 EUR/Jahr).
- Begründung: Der DSMS-Markt ist mit 2.000–12.000 EUR/Jahr für KMU-Kernmodule dicht besetzt und bestehende NC-Apps ersetzen kein VVT/DSFA (Parent `docs/market-analysis/produkte/flz_data_protection.md`, `docs/market-analysis/marktgroessen-preise.md`).
- Status: dokumentiert 2026-12-06 in `docs/architecture.md` (Abschnitt „Produktgrenze: kein VVT-/DSFA-/Incident-Modul“).
