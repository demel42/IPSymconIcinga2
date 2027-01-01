# Versions-Historie

- 2.2.1 @ 01.01.2027 13:46
  - Änderung: nach Änderung des Webhook-Pfads wird der bisherige WebHook abgemeldet; bei deaktivierter oder fehlerhaft konfigurierter Instanz ist der WebHook nicht registriert
  - update submodule CommonStubs
    - Übersetzung: Schaltfläche „Update abschließen“
    - nur noch IPSModuleStrict
    - CommonMaintainHook(): Pflege des WebHooks inkl. Abmelden des vorherigen
    - Fix: Maskierung in Debug-Ausgaben

- 2.2 @ 29.12.2026 15:10
  - Neu: Statusprüfung – Objekte (auf Wunsch mit allen untergeordneten Objekten) lassen sich ignorieren, z. B. eine Kategorie mit Test-Skripten und -Instanzen
  - Fix: Statusprüfung – Verknüpfungen ohne Ziel wurden nicht erkannt
  - Änderung: Vorgabe „kein Objekt“ für die Script-Auswahl neuer Instanzen (`OBJECTID_INVALID`)
  - Fix: README – Typ der Script-Eigenschaften
  - update submodule CommonStubs
    - `MigrateGetVersion()`/`MigrateSetVersion()`, Konstanten `OBJECTID_INVALID`, `OBJECTID_MIN`, `OBJECTID_MAX`

- 2.1.2 @ 26.12.2026 14:28
  - Neu: Hinweis im Formular, wenn der WebHook nicht registriert oder einer anderen Instanz zugeordnet ist
  - interne Änderungen
    - `curl_close()` entfernt (ohne Wirkung seit PHP 8.0)
    - Übersetzungsdateien: eindeutige Gliederungs-Marker (gültiges JSON)
  - update submodule CommonStubs
    - Zuordnung des WebHooks prüfbar, Listen im Formular (Referenzen, Ressourcenverbrauch) 5 bis 20 Zeilen hoch

- 2.1.1 @ 23.12.2026 14:46
  - Fix: Größe der Anfragen an den WebHook begrenzt (256 KB)
  - Änderung: Anfragedaten im Debug maskiert

- 2.1 @ 21.12.2026 11:57
  - Änderung: Konfigurationsformular
    - API-Passwort und WebHook-Passwort verdeckt, mit Schaltfläche _einblenden_/_ausblenden_ lesbar (bisher im Klartext)
    - „Modul-Informationen“ und „Ressourcenverbrauch“ jetzt im Panel „Protokollierung und Debug“; der Experten-Bereich entfällt
    - Auswahlfelder für die Scripte breiter (der Pfad wurde abgeschnitten)
  - update submodule CommonStubs
    - Formular: verdecktes Feld mit _einblenden_/_ausblenden_
    - Formular: Modul-Informationen und Ressourcenverbrauch im Panel „Protokollierung und Debug“
    - Formular: Beschriftung „Geheimnisse wieder ausblenden“

- 2.0 @ 20.12.2026 13:33
  - Änderung: Umstellung auf die Basisklasse `IPSModuleStrict`
    - die Statusvariablen sind schreibgeschützt, `SetValue()` aus eigenen Skripten ist nicht mehr möglich
    - WebHook werden direkt bei Symcon registriert; die bisherigen Einträge in der WebHook-Control werden automatisch entfernt
  - Änderung: Mindestversion Symcon 8.2
  - interne Änderungen
  - update submodule CommonStubs
    - Unterstützung von `IPSModuleStrict`

- 1.19 @ 18.12.2026 15:11
  - Neu: optional Darstellungen statt Variablenprofilen für die Variablen mit Standardprofilen (ab Symcon 9.0; Voreinstellung bei neuen Instanzen)
  - Änderung: Konfigurationsformular: Panel „Protokollierung und Debug“ (Geheimnisse im Debug), Modul-Informationen und Ressourcenverbrauch im Experten-Bereich, Version in der Kopfzeile
  - Änderung: Mindestversion Symcon 8.0
  - update submodule CommonStubs
    - Darstellungen statt Variablenprofilen
    - Formular: Panel „Protokollierung und Debug“, Modul-Informationen als Dialog und auch im Debug
    - bestehende Instanzen behalten beim Update die Variablenprofile (über `Migrate()`)

- 1.18.2 @ 07.12.2026 10:59
  - Fix: Schreibfehler in der Dokumentation
  - interne Änderungen
    - GitHub-Action (Style-Check) entfernt

- 1.18.1 @ 03.12.2026 08:00
  - Änderung: Warnung bei ungeschütztem WebHook (ohne Benutzer/Passwort) steht jetzt oben im Formular direkt unter der Titelzeile statt im Panel "Webhook"

- 1.18 @ 02.12.2026 15:35
  - Fix: Update-Intervall beim Systemstart nur noch bei aktiver Instanz gesetzt
  - Fix: WebHook vergleicht Benutzer/Passwort zeitkonstant und strikt (`hash_equals()`)
  - Änderung: WebHook antwortet bei deaktivierter Instanz mit HTTP 503
  - Neu: Hinweis im Formular (Panel "Webhook"), solange Benutzer oder Passwort für den WebHook fehlen
  - Fix: die Plugin-Scripte (`docs/*_ipsymcon.php`) schickten die WebHook-Zugangsdaten zusätzlich als POST-Felder; sie werden dort nicht mehr mitgeschickt und im Modul entfernt, bevor sie ins Debug oder an die Scripte gelangen (Plugin-Scripte in Icinga bitte aktualisieren)
  - Änderung: Zugangsdaten (API-Passwort, WebHook-Authentifizierung) werden im Debug maskiert; im Panel „Information“ lassen sie sich für eine begrenzte Zeit einblenden
  - Fix: Antwort der Icinga-API wird auf gültiges JSON geprüft
  - Fix: Check "status": `messages/s` wird aus der fortlaufenden Meldungsnummer berechnet und ist damit auch bei vielen Meldungen (Ringpuffer zwischen zwei Checks übergelaufen) korrekt; `updates/s` und `logs/s` nur, solange die Meldungen noch im Ringpuffer stehen
  - Fix: Check "status" liefert auch dann ein Ergebnis (ohne Nachrichten-Raten), wenn der Symcon-Snapshot nicht verfügbar ist, statt mit HTTP 404 bzw. einem PHP-Fehler abzubrechen
  - Fix: `Query4Host()`/`Query4Service()` akzeptieren als Einzelwert auch Namen, die wie JSON-Zahlen aussehen
  - Versions-Historie aus dem README nach CHANGELOG.md verschoben; Mindestversion im README an `library.json` (6.2) angeglichen
  - interne Änderungen
  - update submodule CommonStubs
    - `GetArrayElem()` korrigiert
    - `MaskSecrets()` inkl. optionaler unmaskierter Ausgabe
    - `GetOAuthState()`, `CheckOAuthState()`, `ClearOAuthState()`, `UnregisterOAuth()`
    - Fix `UnregisterHook()`
    - Submodul `.style` entfernt

- 1.17 @ 10.05.2026 17:28
  - Fix: Änderung von deprecated php code
  - Verbesserung: beim Löschen einer Instanz werden die zugehörigen WebHook-Einträge ebenfalls gelöscht
  - update submodule CommonStubs

- 1.16 @ 27.03.2026 14:07
  - Fix: Anpassung für IPS 9
  - interne Änderung
  - update submodule CommonStubs

- 1.15 @ 02.01.2025 14:28
  - interne Änderung
  - update submodule CommonStubs

- 1.14 @ 06.02.2024 09:46
  - Verbesserung: Angleichung interner Bibliotheken anlässlich IPS 7
  - update submodule CommonStubs

- 1.13 @ 03.11.2023 11:06
  - Fix: Verhinderung von Division durch 0
  - Neu: Ermittlung von Speicherbedarf und Laufzeit (aktuell und für 31 Tage) und Anzeige im Panel "Information"
  - update submodule CommonStubs

- 1.12 @ 04.07.2023 14:44
  - Vorbereitung auf IPS 7 / PHP 8.2
  - update submodule CommonStubs
    - Absicherung bei Zugriff auf Objekte und Inhalte

- 1.11.1 @ 07.10.2022 13:59
  - update submodule CommonStubs
    Fix: Update-Prüfung wieder funktionsfähig

- 1.11 @ 07.07.2022 12:10
  - einige Funktionen (GetFormElements, GetFormActions) waren fehlerhafterweise "protected" und nicht "private"
  - interne Funktionen sind nun private und ggfs nur noch via IPS_RequestAction() erreichbar
  - Fix: Angabe der Kompatibilität auf 6.2 korrigiert
  - Verbesserung: IPS-Status wird nur noch gesetzt, wenn er sich ändert
  - update submodule CommonStubs

- 1.10.5 @ 17.05.2022 15:38
  - update submodule CommonStubs
    Fix: Absicherung gegen fehlende Objekte

- 1.10.4 @ 10.05.2022 15:06
  - update submodule CommonStubs
  - SetLocation() -> GetConfiguratorLocation()
  - weitere Absicherung ungültiger ID's

- 1.10.3 @ 01.05.2022 12:39
  - Webhook besser prüfen

- 1.10.2 @ 29.04.2022 18:16
  - Überlagerung von Translate und Aufteilung von locale.json in 3 translation.json (Modul, libs und CommonStubs)

- 1.10.1 @ 26.04.2022 15:01
  - Implememtierung einer Update-Logik
  - Übersetzung vervollständigt
  - diverse interne Änderungen
  - IPS-Version ist nun minimal 6.0

- 1.10 @ 16.04.2022 12:11
  - Anpassungen an IPS 6.2 (Prüfung auf ungültige ID's)
  - Möglichkeit der Anzeige der Instanz-Referenzen sowie referenzierte Statusvariablen sowie Timer
  - diverse interen Änderungen
  - potentieller Namenskonflikt behoben
  - Aktualisierung von submodule CommonStubs

- 1.9 @ 22.12.2021 14:48
  - weitere Absicherung von IPS_GetSnapshotChanges()
  - Anzeige von Modul/Bibliotheks-Informationen

- 1.8 @ 14.07.2021 18:01
  - IPS_GetSnapshotChanges() abgesichert
  - Schalter "Instanz ist deaktiviert" umbenannt in "Instanz deaktivieren"

- 1.7 @ 12.07.2021 14:13
  - PHP_CS_FIXER_IGNORE_ENV=1 in github/workflows/style.yml eingefügt
  - Berecnung des TPS ersetzt durch MPS (messages/sec), UPS (variable-updates/sec), LPS (logmessages/sec)

- 1.6 @ 23.07.2020 12:11
  - Nacharbeit zu 'strict_types=1'
  - LICENSE.md hinzugefügt
  - lokale Funktionen aus common.php in locale.php verlagert
  - Traits des Moduls haben nun Postfix "Lib"
  - GetConfigurationForm() überarbeitet
  - define's durch statische Klassen-Variablen ersetzt

- 1.5 @ 06.01.2020 11:17
  - Nutzung von RegisterReference() für im Modul genutze Objekte (Scripte, Kategorien etc)
  - SetTimerInterval() erst nach KR_READY

- 1.4 @ 01.01.2020 18:52
  - Anpassungen an IPS 5.3
    - Formular-Elemente: 'label' in 'caption' geändert
  - Schreibfehler korrigiert

- 1.3 @ 10.10.2019 17:27
  - Anpassungen an IPS 5.2
    - IPS_SetVariableProfileValues(), IPS_SetVariableProfileDigits() nur bei INTEGER, FLOAT
    - Dokumentation-URL in module.json
  - Icinga-Plugin: Überprüfung von Objekten hinzugefügt
  - Umstellung auf strict_types=1
  - Umstellung von StyleCI auf php-cs-fixer

- 1.2 @ 09.08.2019 14:32
  - Schreibfehler korrigiert

- 1.1 @ 29.03.2019 16:19
  - SetValue() abgesichert

- 1.0 @ 13.03.2019 08:22
  - Initiale Version
