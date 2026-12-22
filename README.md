# BWT Perla für IP-Symcon

Das Modul liest eine Enthärtungsanlage BWT Perla über deren lokale API aus und zeigt sie in einer eigenen Kachel an. Es ist kein offizielles Produkt von BWT.

## Voraussetzungen

- IP-Symcon ab Version 9.1 mit Kachel-Visualisierung
- BWT Perla mit aktivierter lokaler API (an der Anlage: Einstellungen > Allgemein > Verbindung)
- Login-Code aus der Registrierungsmail von BWT

## Einrichtung

1. In IP-Symcon unter „Module Control“ die Adresse `https://github.com/Loerdy/symcon-bwt-perla` hinzufügen.
2. Eine Instanz „BWTPerla“ anlegen.
3. IP-Adresse und Login-Code eintragen und übernehmen.

| Einstellung | Bedeutung | Standard |
|---|---|---|
| Aktiv | Abfrage ein- oder ausschalten | ein |
| IP-Adresse oder Hostname | Adresse ohne `http://` und ohne Port | leer |
| Login-Code | Passwort der lokalen API | leer |
| Abfrageintervall | 30 bis 3600 Sekunden | 60 s |
| Verbrauchsdiagramm anzeigen | ruft zusätzlich alle 15 Minuten die Verlaufsdaten ab | ein |
| Optionale Statusvariablen | jede Variable einzeln wählbar | alle aus |

Die Kachel funktioniert ohne Statusvariablen. Beim Abwählen wird eine Variable gelöscht; ihre Objekt-ID und die Archivzuordnung gehen dabei verloren.

## Kachel

Je nach Größe zeigt die Kachel mehr oder weniger: Salzfüllstand und Anlagenmeldung sind immer sichtbar, dazu kommen Tagesmenge, Wasserhärte und Durchfluss, das Verbrauchsdiagramm und zuletzt Regeneration, Restkapazität und Wartungen.

Maximiert kommen Monats- und Jahresmenge, Tagesdurchschnitt, Anzahl der Regenerationen, Salzverbrauch und Firmware hinzu. Auf dem Smartphone lässt sich diese Ansicht scrollen.

- „Heute aufbereitet“ und das Diagramm zählen das enthärtete Wasser. Der tatsächliche Verbrauch ist höher, weil die Anlage Rohwasser beimischt.
- „Restkapazität“ ist berechnet: Kapazität der Säule (ml·°dH) geteilt durch die Rohwasserhärte.
- Ohne Verbindung bleiben die letzten Werte stehen, mit Hinweis und Zeitstempel.

## PHP-Funktion

`BWTP_Update(int $InstanzID): bool` ruft die Anlage sofort ab und liefert `true`, wenn aktuelle Werte gelesen wurden.

## Fehlersuche

| Status | Ursache |
|---|---|
| 201 | Adresse oder Intervall ungültig |
| 202 | Anlage nicht erreichbar |
| 203 | Login-Code falsch |
| 204 | Antwort der Anlage nicht lesbar |

Das Debug-Fenster der Instanz zeigt jede Antwort der Anlage. Der Login-Code wird dort nicht ausgegeben.
