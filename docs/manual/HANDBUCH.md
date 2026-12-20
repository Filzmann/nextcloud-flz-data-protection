# Filzmann Datenschutz-Center

Das Datenschutz-Center (`flz_data_protection`) ist die zentrale, eigenständige App
für den öffentlichen Datenschutzvertrag: Sie bündelt Auskunft (Art. 15 DSGVO),
Verarbeitungsverzeichnis, Retention und Freigaben aller Fach-Apps — ohne selbst
deren Daten zu speichern.

## Für Anwenderinnen und Anwender

### Übersicht (Hauptansicht)

Die Hauptansicht zeigt die registrierten Provider und Verarbeitungen der
angeschlossenen Apps sowie den Status der Retention. Fehlende oder inkompatible
Provider werden sichtbar ausgewiesen; SQL-, Reflection- oder Datei-Fallbacks sind
verboten.

![Hauptansicht mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

### Auskunft (Art. 15) und Freigaben

Im Art.-15-Bereich stellen Sie eine Auskunftsanfrage für eine betroffene Person; die
App konsumiert die app-eigenen PersonalDataProvider der Fach-Apps und liefert deren
Daten aus — sie ist niemals deren Source of Truth. Freigaben und Retention-Vorschläge
werden pro App angezeigt.

![Art.-15-Auskunft mit synthetischen Demo-Daten](screenshots/art15.png)

### Bedienung

Über die Tabs wechseln Sie zwischen Verarbeitungen, Provider-Status, Retention und
Einstellungen. Jede Ansicht achtet auf Datensparsamkeit: nur der erforderliche
Consumer-Ausschnitt wird geliefert.

![Bedienung mit synthetischen Demo-Daten](screenshots/bedienung.png)

## Für Administratorinnen und Administratoren

### Einrichtung

Aktivieren Sie `flz_data_protection` als zentrale Datenschutz-Plattform (Kategorie B).
Fach-Apps registrieren ihre `PersonalDataProvider`, `ProcessingMetadataProvider` und
`RetentionProvider` über die öffentlichen Registrierungs-Events (V1). Der
Admin-Bereich zeigt Audit-Historie und Retention-Ausführungen.

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

### Demo-Content

`occ flz_data_protection:demo:seed` / `occ flz_data_protection:demo:cleanup`; der
Demo-Content aller Apps lässt sich zentral über `flz_organization` durch den
Datenschutzbeauftragten (de-)aktivieren.

### Querverträge zu anderen Apps

Dies ist die zentrale Integrations-App: Jede Fach-App mit personenbezogenen Daten
liefert Auskunft und Retention ausschließlich über die öffentlichen Provider-Grenzen
dieser App. Es ist ratsam, das Datenschutz-Center immer zusammen mit den Fach-Apps
zu betreiben, damit Art.-15-Anfragen vollständig beantwortet werden können.

## Anhang für Entwicklerinnen und Entwickler: offene Verträge (V1)

Öffentliche V1-Grenze (kanonisch: `lib/PublicApi/V1/`, Vertragsdoku
`docs/privacy-provider-guide.md` im Parent):

- `PersonalDataProvider`, `ProcessingMetadataProvider`, `RetentionProvider` samt
  Registrierungs-Events (`RegisterPersonalDataProvidersEvent`,
  `RegisterProcessingMetadataProvidersEvent`, `RegisterRetentionProvidersEvent`),
  jeweils mit `contractVersion` im Payload.
- `DataProtectionCapability`, `ProductFamilyCapability` (Version 1.0).
- Regeln: fail-closed (fehlender Provider wird sichtbar als UNKNOWN/partial
  ausgewiesen), additive Änderungen, deny by default, keine Fallbacks auf
  SQL/Reflection/Dateien.
- Demo-Content-Vertrag DC-01: `flz_data_protection:demo:seed` / `:demo:cleanup`.

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
