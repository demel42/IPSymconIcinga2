# IPSymconIcinga2

[![IPS-Version](https://img.shields.io/badge/Symcon_Version-8.2+-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Code](https://img.shields.io/badge/Code-PHP-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)
6. [Anhang](#6-anhang)
7. [Versions-Historie](#7-versions-historie)

## 1. Funktionsumfang

Icinga (https://de.wikipedia.org/wiki/Icinga) ist ein System zur überwachung von Servern und beliebigen Diensten. Mit der Erweiterung Icinga-Director gibt es ein ein graphisches Frontend, das (fast) die komplette Konfiguration per Browser erlaubt.
Icinga basiert auf einem Fork von Nagios aus 2009, enthät aber inzwischen deutliche Erweiterungen.

Die Dokumentation ist umfangreich (https://icinga.com, https://icinga.com/docs/icinga1/latest/de) und erlaubt, nach einer gewissen Beschäftigung mit Icinga, eine recht einfache Etablierung eines Systems.

Durch die Verwendung eines Docker-Containers (ich habe diesen https://hub.docker.com/r/jordan/icinga2 eingesetzt), kommt man sehr schnell zu einem funktonierenden System.


Das Modul erlaubt eine Verbindung mit Icinga2 in beide Richtungen:

### Check-Command
Es steht ein Check-Command zur Verfügung, um von Icinga aus die Funktionsfähighkeit von IP-Symcon dezidiert zu überprüfen.
Es gibt einen Standard-Test, der so eingesetzt, aber auvh durch ein eigenes Script ersetzt werden kann.

### Notification-Command
Es steht ein Notification-Command zur Verfügung um Benachrichtigungen von Icinga über IP-Symcon durchführen zu können.
Es muss ein entsprechendes Script angeben werden, mit Hilfe dessen die  Benachrichtigungen durchgeführt werden, ein Beispiel findet sich im Verzeichnis _docs_.

### Event-Command
Es steht ein Event-Command zur Verfügung, um bei in Icinga erkannten Fehlerzuständen über IP-Symcon Aktionen durchführen zu können.
Es muss ein entsprechendes Script angeben werden, damit Aktionen durchgeführt werden, ein Beispiel findet sich im Verzeichnis _docs_.

### API-Interface
Ein einfaches Interface zu der Icinga-API ermöglicht es, beliebige Informationen aus Icinga abrufen zu können.
Das Implementierung beshränkt sich auf die Abfrage von Objekt-Daten, die vielfältigen Möglichkeiten, Icinga durch die API zu konfigurieren und zu steuern sind nicht realisiert.
Über diese Funktion werden auch zyklisch ein paar Informationen aus Icinga abgeholt und in IP-Symcon dargestellt

## 2. Voraussetzungen

 - Symcon ab Version 8.2
 - Icinga2-Instanz mit aktivertem API-Zugrif

Hinweis: Die Statusvariablen werden ausschließlich vom Modul beschrieben; ein `SetValue()` aus eigenen Skripten auf diese Variablen ist nicht möglich (ab Version 2.0).

## 3. Installation

### IP-Symcon

Die Konsole von IP-Symcon öffnen. Im Objektbaum unter Kerninstanzen die Instanz __*Modules*__ durch einen doppelten Mausklick öffnen.

In der _Modules_ Instanz rechts oben auf den Button __*Hinzufügen*__ drücken.

In dem sich öffnenden Fenster folgende URL hinzufügen:

`https://github.com/demel42/IPSymconIcinga2.git`

und mit _OK_ bestätigen.

Anschließend erscheint ein Eintrag für das Modul in der Liste der Instanz _Modules_

In IP-Symcon nun _Instanz hinzufügen_ (_CTRL+1_) auswählen unter der Kategorie, unter der man die Instanz hinzufügen will, und Hersteller _(sonstiges)_ und als Gerät _Icinga2_ auswählen.

### Icinga2
es müssen die 3 Kommandos _check_ipsymcon.php_, _notify_ipsymcon.php_ und _event_ipsymcon.php_ eingerichtet werden. Dazu diese Script an einen geeigneten Ort kopieren (z.B. die entsprechende _CustomPluginDir_). Weiterhin müssen die Kommandos in Icinga defineirt werden, siehe hierzu die entsprechendes Angaben in den _.txt_-Dateien.

Für ein Notify- und Event-Scripte liegen dort ebenfalls Beispiele parat ebenso wie einfache Beispiel zu ABruf von Daten.

## 4. Funktionsreferenz

`variant Icinga2_QueryObject(int $InstanzID, string $obj, string $query)`<br>
Durchführung einer Querry des Bereiches _objects_.
Daber bezeichnet _obj_ den Unterbereich, z.B. _hosts_ oder _services_.
Die _query_ muss gemäß der Icinga-API aufgebaut sein.

Das Ergebnis ist eine JSNO-Stuktur.

`variant Icinga2_Query4Host(int $InstanzID, string $hosts)`<br>
Abfrage von Daten einem/einer Liste von Hosts.

Das Ergebnis ist eine JSNO-Stuktur.

`variant Icinga2_Query4Service(int $InstanzID, string $services, string $hosts)`<br>
Abfrage von Daten einem/einer Liste von Services, optional eingeschränkt auf bestimmte Hosts.

Das Ergebnis ist eine JSNO-Stuktur.

## 5. Konfiguration

### Variablen

| Eigenschaft             | Typ     | Standardwert | Beschreibung |
| :---------------------- | :------ | :----------- | :----------- |
| Instanz deaktivieren    | boolean | false        | Instanz temporär deaktivieren (der WebHook antwortet dann mit HTTP 503) |
|                         |         |              | |
| Host                    | string  |              | Icinga-Server |
| Port                    | integer | 5665         | Icinga-API-Port |
| HTTPS verwenden         | boolean | true         | Zugriff auf Icinga per HTTPS |
| API-Benutzer            | string  |              | Icinga-API-Benutzer |
| API-Passwort            | string  |              | Passwort des API-Benutzer; verdeckt, mit _einblenden_ lesbar |
| Benutzer                | string  |              | optionaler Benutzer für den Zugriff auf den WebHook (dringend empfohlen, ohne Benutzer/Passwort ist der WebHook ungeschützt; das Formular weist dann oben, direkt unter der Titelzeile, darauf hin). In den Icinga-Kommandos als `webhook_user`/`webhook_password` angeben |
| Passwort                | string  |              | Passwort des WebHook-Benutzers; verdeckt, mit _einblenden_ lesbar |
| Check-Script            | integer |              | optionales Script für eigene Checks |
| Notify-Script           | integer |              | Script für die Abarbeitung von Icinga-Benachrichtigungen |
| Event-Script            | integer |              | Script für die Abarbeitung von Icinga-Ereignissen |
| Aktualisiere Status ... | integer | 60           | Aktualisierungsintervall, Angabe in Sekunden |
| Zu ignorierende Objekte | table   |              | Objekte, die bei der Statusprüfung nicht als Fehler zählen, siehe unten |

Statusprüfung (Kommando _check_ mit `mode=status`, ohne eigenes Check-Script): gezählt werden Instanzen mit Fehlerstatus, fehlerhafte Skripte, Verknüpfungen ohne Ziel, Ereignisse ohne auslösende Variable und Objekte ohne übergeordnetes bzw. mit fehlendem untergeordneten Objekt; jeder dieser Fehler ergibt den Status _WARNING_.
Unter _Statusprüfung_ → _Zu ignorierende Objekte_ lassen sich Objekte davon ausnehmen (Spalten _Objekt_ und _inklusive untergeordneter Objekte_), z. B. eine Kategorie mit Test-Skripten und -Instanzen. Die Gesamtzahlen bleiben davon unberührt; im Debug sind die ausgenommenen Objekte mit `=> ignored` gekennzeichnet.

Anfragen an den WebHook über 256 KB werden mit HTTP 413 abgewiesen. Ist der WebHook nicht registriert oder einer anderen Instanz zugeordnet, weist ein Hinweis oben im Formular darauf hin.

_Darstellungen statt Variablenprofilen_ (ab Symcon 9.0): die Variablen mit Standardprofilen (`~UnixTimestamp`) erhalten statt des Variablenprofils eine passende Darstellung.
Voreinstellung: bei einer neu angelegten Instanz Darstellungen, bei bestehenden Instanzen weiterhin Variablenprofile. Eine eigene Darstellung bzw. ein eigenes Profil an einer Variable hat Vorrang. Unter Symcon < 9.0 ist die Einstellung nicht sichtbar.

Im Panel _Protokollierung und Debug_ können Zugangsdaten im Debug für eine begrenzte Zeit unmaskiert angezeigt werden (_Geheimnisse im Debug anzeigen_); standardmäßig werden sie durch `***` ersetzt. Dort stehen auch die Schaltflächen „Modul-Informationen“ und „Ressourcenverbrauch“.

#### Schaltflächen

| Bezeichnung         | Beschreibung |
| :------------------ | :----------- |
| API-Zugriff prüfen  | Zugriff auf die Icinga-API prüfen |
| Aktualisiere Status | aktuellen Icinga-Status holen |

## 6. Anhang

GUIDs

- Modul: `{0E497B51-C4F0-4F68-9D98-F7BC3AE07CA3}`
- Instanzen:
  - Icinga2: `{970F623C-2A4B-4DB3-8C65-786381567D50}`

## 7. Versions-Historie

Siehe [CHANGELOG.md](CHANGELOG.md).
