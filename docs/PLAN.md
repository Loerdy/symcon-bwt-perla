# BWT Perla – Umsetzungsplan

Stand: 22.12.2026. Der Code für Version 0.1.0 liegt im Repository. Er ist gegen einen nachgebauten Webserver geprüft, aber noch nicht in IP-Symcon und nicht an der echten Anlage.

## 1. Entscheidungen

| Thema | Entscheidung | Grund |
|---|---|---|
| Datenquelle | Das Modul fragt die Anlage selbst ab | Der JSON Decoder belegt 32 Variablen; das Modul braucht keine |
| Module | ein Gerätemodul, kein Splitter | eine Anlage, eine HTTP-Adresse |
| Zwischenspeicher | Instanzpuffer im RAM | schont den Flash der SymBox |
| Statusvariablen | acht, einzeln wählbar, alle aus | Lizenzlimit |
| HTTP | cURL | unterscheidet „falscher Login-Code“ von „nicht erreichbar“ |
| Kachel | HTML-SDK, eine Datei, keine Bibliotheken | passt sich Größe sowie hellem und dunklem Design an |
| Basisklasse | `IPSModuleStrict`, ab IP-Symcon 9.1 | entspricht der eigenen Umgebung |

## 2. Datenfluss

```text
Timer (60 s) → Update() → request() → normalize() → Puffer ─┬→ Kachel (handleMessage)
                             │                               └→ gewählte Variablen
                             └ alle 15 min: GetDailyData, GetMonthlyData, GetYearlyData
```

Kern von `Update()` (gekürzt, vollständig in `BWTPerla/module.php`):

```php
$state['data'] = $this->normalize($this->request($host, 'GetCurrentData'));
$state['updated'] = time();
$this->updateHistory($host, $state);
$this->SetBuffer(self::BUFFER_STATE, json_encode($state, JSON_THROW_ON_ERROR));
```

## 3. API-Felder und ihre Verwendung

| API-Feld | Verwendung |
|---|---|
| `RegenerativLevel`, `RegenerativRemainingDays` | Salzbehälter, Reichweite, Datum |
| `WaterTreatedCurrentDay_l`, `…Month_l`, `…Year_l` | Tagesmenge, Summen im Diagramm |
| `CurrentFlowrate_l_h` | Durchfluss, Animation der Leitung |
| `HardnessIN_dH`, `HardnessOUT_dH` | Härte vor und nach der Anlage |
| `ActiveErrorIDs`, `ShowError`, `OutOfService` | Meldungszeile |
| `LastRegenerationColumn1/2`, `CapacityColumn1/2_ml_dH` | letzte Regeneration, Restkapazität |
| `LastServiceCustomer`, `LastServiceTechnican` | Wartungen |
| `HolidayModeStartTime` | Hinweis Urlaubsmodus |
| `BlendedWaterSinceSetup_l`, `RegenerationCountSinceSetup` | maximierte Kachel, optionale Variablen |
| `RegenerativSinceSetup_g`, `FirmwareVersion` | maximierte Kachel |
| `Hardness…_CaCO3/_fH/_mmol_l`, `DosingSinceSetup_ml`, `WaterSinceSetup_l`, `RegenerationCounterColumn1/2` | nicht verwendet |

## 4. Schritte

### Phase 0 – Anlage prüfen (vor dem ersten Commit)

- [ ] Prüfen, ob die Anlage neben `GetCurrentData` auch die Verlaufsdaten liefert. `curl` fragt nach dem Login-Code:

```powershell
curl.exe -u user http://<IP>:8080/api/GetCurrentData
curl.exe -u user http://<IP>:8080/api/GetDailyData
curl.exe -u user http://<IP>:8080/api/GetMonthlyData
curl.exe -u user http://<IP>:8080/api/GetYearlyData
```

- [ ] Bei `GetMonthlyData` klären: Stehen kommende Tage auf 0, oder enthalten sie noch Werte des Vormonats? Bei `GetYearlyData` dasselbe für kommende Monate. Im zweiten Fall muss `readSeries()` die Zukunft ausblenden.

Fehlen die drei Verlaufsbefehle, blendet die Kachel das Diagramm aus. Alles andere funktioniert weiter.

### Phase 1 – Repository

- [x] Zwei GUIDs erzeugen und eintragen (`library.json`, `BWTPerla/module.json`).
- [x] GitHub-Repository `symcon-bwt-perla` anlegen.
- [ ] Mit `git status` prüfen, dass `AGENTS.md` nicht auftaucht; dann Commit und Push.

### Phase 2 – Test in IP-Symcon

- [ ] Library in Module Control hinzufügen, Instanz anlegen, Status „aktiv“.
- [ ] Werte mit dem JSON Decoder vergleichen.
- [ ] Falschen Login-Code eintragen → Status 203; falsche IP → Status 202, je genau ein Logeintrag.
- [ ] IP-Symcon neu starten → Kachel füllt sich ohne Eingriff.
- [ ] Statusvariable an- und abwählen.
- [ ] Kachel klein, groß und im Vollbild, hell und dunkel, in Browser und App ansehen.
- [ ] Bei laufendem Wasser prüfen, ob Durchfluss und Animation reagieren.

### Phase 3 – JSON Decoder ablösen

- [ ] Beide etwa eine Woche parallel laufen lassen.
- [ ] Klären, welche archivierten Variablen weiter gebraucht werden. Die Variablen des Moduls bekommen neue IDs; der bisherige Verlauf bleibt an den alten Variablen hängen.
- [ ] Links, Skripte und Ereignisse umstellen, erst danach die alte Instanz löschen.

### Phase 4 – Release

- [ ] Changelog-Eintrag `[0.1.0]`, Tag `v0.1.0` (`"version": "0.1"`, `"build": 0`).

## 5. Mögliche Erweiterungen

- Push-Nachricht bei neuer Meldung oder wenig Salz.
- Geschätzter Gesamtverbrauch: aufbereitete Menge ÷ (1 − Weichwasserhärte ÷ Rohwasserhärte). Mit den Werten vom 22.12. ergibt das 815.937 l; der Zähler der Anlage steht auf 813.855 l, Abweichung 0,3 %.
- Hinweis auf Leckage bei stundenlangem Durchfluss.

## 6. Risiken

- Die Bedeutung der Meldungs-IDs und die drei Verlaufsbefehle stammen aus Open-Source-Projekten für Home Assistant ([bwt_api](https://github.com/dkarv/bwt_api), [ha-bwt-perla-api](https://github.com/mcbane1981/ha-bwt-perla-api)). Die Original-PDF von BWT war nicht abrufbar. Vor dem Release mit der eigenen API-Anleitung abgleichen.
- Die Verbindung zur Anlage ist unverschlüsseltes HTTP und gehört nur ins Heimnetz.
