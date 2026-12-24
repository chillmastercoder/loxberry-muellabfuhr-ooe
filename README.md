# Müllabfuhr Oberösterreich – LoxBerry Plugin

LoxBerry-Plugin, das die persönlichen Abfuhrtermine für Adressen in **Oberösterreich** von
[ooe-umweltverbaende.at](https://www.ooe-umweltverbaende.at/allgemein/module/wann_wird_mein_abfall_abgeholt.html)
lädt und für die **Loxone Visualisierung** bereitstellt – als statische HTML-Seite für den
**WebPage-Baustein** und als HTTP-API für **Virtuelle Eingänge**.

Die Adresse wird im Plugin eingegeben (Bezirk, Ort, Straße, Hausnummer). Das Plugin löst sie über die
Standortsuche der Website auf, folgt der Weiterleitung zur Bezirksseite, liest den persönlichen
Abholkalender aus und speichert die Termine lokal. Ein stündlicher Cronjob aktualisiert die Daten,
wenn der letzte Versuch mindestens 6 Stunden zurückliegt.

## Funktionen

- allgemeine Adresseingabe für Oberösterreich: Bezirk, Ort, Straße, Hausnummer
- unterstützt die 16 Bezirke, die auf der OÖ-Umweltverbände-Website einen Abholkalender bereitstellen
  (Linz und Steyr leiten auf eigene Unternehmen weiter, siehe unten)
- automatische Auflösung von Bezirk, Ort, Straße und Hausnummer über die AJAX-Endpunkte der Quellwebsite
- Auswahl des Abfuhrrhythmus, wenn die Quelle mehrere Rhythmen anbietet (z. B. Restabfall 2-, 4- oder wöchentlich)
- **statische HTML-Seite `next.html`** mit dem Inhalt „Nächste Abholungen“ für den Loxone WebPage-Baustein
- öffentliche API unter `/plugins/muellabfuhr_ooe/api.php` (JSON und einfacher Text für Loxone-Virtuelleneingänge)
- automatische Aktualisierung per Cron (`cron.hourly`, fällig alle 6 Stunden) und manuell per Knopfdruck
- deutsche und englische Oberfläche; die Sprache folgt der in LoxBerry eingestellten Sprache (Englisch dient als Fallback)
- Fehlerbehandlung: Bei einem fehlgeschlagenen Abruf bleiben die zuletzt erfolgreichen Termine erhalten
- Update-sicher: `preupgrade.sh` / `postupgrade.sh` sichern Konfiguration und Termine bei Plugin-Updates

## Voraussetzungen

- LoxBerry **2.2 oder neuer** (Plugin-Interface 2.0; läuft auch auf LoxBerry 3.x und 4.x)
- Python 3 (auf LoxBerry vorhanden; nur Standardbibliothek, keine zusätzlichen Pakete)
- PHP (auf LoxBerry vorhanden)
- Internetzugang des LoxBerrys zu `www.ooe-umweltverbaende.at`
- Loxone Miniserver mit Netzwerkzugriff auf den LoxBerry (für die Visualisierung)

Es werden keine zusätzlichen apt-Pakete oder Python-Module benötigt.

## Installation

1. Die fertige ZIP-Datei `dist/muellabfuhr_ooe-2.0.2.zip` herunterladen.
   (Alternativ den Inhalt dieses Repositorys mit `plugin.cfg` im ZIP-Wurzelverzeichnis verpacken.)
2. Im LoxBerry unter **System → Plugins → Plugin installieren** die ZIP-Datei hochladen und installieren.
   Falls noch das frühere Plugin **Müllabfuhr Rohrbach** (`muellabfuhr_rohrbach`) installiert ist:
   dieses zuerst deinstallieren – das allgemeine Plugin hat einen neuen Namen und Ordner und wird
   von LoxBerry als eigenes Plugin behandelt.
3. Nach der Installation erscheint das Plugin **Müllabfuhr Oberösterreich** in der Plugin-Übersicht.
   Es ist noch keine Adresse hinterlegt; `postinstall.sh` erzeugt nur die Platzhalter-Seite `next.html`.
4. Plugin öffnen, unter **Adresse eingeben** Bezirk, Ort, Straße und Hausnummer eintragen und auf
   **Speichern & Termine laden** klicken.
5. Falls die Quelle mehrere Abfuhrrhythmen anbietet, erscheint der Abschnitt **Abfuhrrhythmus wählen**.
   Dort den passenden Rhythmus (z. B. Restabfall 2-, 4- oder wöchentlich) auswählen und speichern.

### Unterstützte Bezirke

Braunau am Inn, Eferding, Freistadt, Gmunden, Grieskirchen, Kirchdorf an der Krems, Linz-Land, Perg,
Ried im Innkreis, Rohrbach, Schärding, Steyr-Land, Urfahr-Umgebung, Vöcklabruck, Wels, Wels-Land.

**Linz und Steyr:** Die allgemeine Seite der OÖ Umwelt Verbände leitet für diese beiden Bezirke auf
externe Seiten weiter (LINZ AG bzw. Stadtbetriebe Steyr). Diese Seiten haben keinen Kalender im hier
ausgewerteten Format und werden vom Plugin nicht unterstützt. Im Bezirk **Freistadt** meldet die Quelle
für manche Adressen „Die Abholtermine sind derzeit nicht verfügbar“ (dort gibt es überwiegend ein
Bring-System); die Meldung wird im Plugin angezeigt.

### Konfiguration

Die Adresse liegt in `<LBHOMEDIR>/config/plugins/muellabfuhr_ooe/config.json` und wird über die
Plugin-Oberfläche befüllt. Ab Werk ist sie leer:

```json
{
  "district": "",
  "city": "",
  "street": "",
  "house_number": ""
}
```

Sobald eine Adresse gespeichert wurde, stehen dort Bezirk, Ort, Straße und Hausnummer. Optional kann
bei mehreren Rhythmen eine Auswahl ergänzt werden:

```json
{
  "intervals": {
    "restabfall": "4-wöchentlich"
  }
}
```

Die Termine und der Status liegen unter `<LBHOMEDIR>/data/plugins/muellabfuhr_ooe/`:
`data.json`, `status.json`, `update.lock`. Das Log steht in
`<LBHOMEDIR>/log/plugins/muellabfuhr_ooe/update.log`.

## Einbindung in Loxone

Die öffentlichen Seiten liegen unter `webfrontend/html` (ohne LoxBerry-Login), damit der Miniserver
sie abfragen kann.

### WebPage-Baustein (statische HTML)

Bei jeder Aktualisierung erzeugt das Plugin die statische Seite `next.html` mit dem Inhalt
**„Nächste Abholungen“** (Adresse, Stand, nächste Termine mit Datum, Wochentag und Tagen). Sie enthält
kein JavaScript und keine externen Dateien.

In Loxone Config einen **WebPage-Baustein** anlegen und als URL eintragen:

```text
http://<LOXBERRY-IP>/plugins/muellabfuhr_ooe/next.html
```

Die Seite ist auf kleine Einbettungen (z. B. 380 px Breite) optimiert und zeigt die nächsten 8 Termine.
Bei jeder Datenaktualisierung (Cron oder manuell im Plugin) wird sie neu geschrieben.

### Virtuelle Eingänge in Loxone Config

Die API liefert für `value=...` nur den reinen Wert als `text/plain` – ein Parser ist im Virtuellen
Eingang nicht nötig. **Basis-URL** (Beispiel, bitte IP/Hostname des LoxBerrys einsetzen):

```text
http://<LOXBERRY-IP>/plugins/muellabfuhr_ooe/api.php
```

1. In Loxone Config einen **Virtuellen Eingang** (HTTP) anlegen.
2. Als URL eine der Tabellen-URLs eintragen.
3. **Abfragezyklus** z. B. auf `3600` Sekunden (1 Stunde) stellen – die Daten ändern sich täglich.
4. Keinen Parser verwenden, wenn die Antwort direkt der Wert ist (z. B. `5`, `29.12.2026`).

| Zweck | URL | Beispielantwort (Stand 24.12.2026) |
| --- | --- | --- |
| Restabfall – Tage bis zur Abholung | `http://<LOXBERRY-IP>/plugins/muellabfuhr_ooe/api.php?waste=restabfall&value=days` | `5` |
| Restabfall – Datum | `.../api.php?waste=restabfall&value=date_de` | `29.12.2026` |
| Restabfall – Anzeigetext | `.../api.php?waste=restabfall&value=display` | `Restabfall in 5 Tagen (29.12.2026)` |
| Bioabfall – Tage | `.../api.php?waste=bioabfall&value=days` | `5` |
| Bioabfall – 2. Termin (Datum) | `.../api.php?waste=bioabfall&value=date_de&n=2` | `05.01.2027` |
| Gelber Sack – Tage | `.../api.php?waste=gelbersack&value=days` | `6` |
| Nächste Abholung (alle Arten) – Tage | `.../api.php?waste=all&value=days` | `5` |
| Nächste Abholung – Anzeige | `.../api.php?waste=all&value=display` | `Restabfall in 5 Tagen (29.12.2026)` |
| Nächste Abholung – Zusammenfassung | `.../api.php?waste=all&value=summary` | `Nächste Abholung: Restabfall in 5 Tagen (29.12.2026)` |
| Alle Termine als JSON | `.../api.php` | vollständiges JSON |

Die verfügbaren Abfallarten hängen von Bezirk und Adresse ab (z. B. `restabfall`, `bioabfall`,
`gelber-sack`, `altpapier`, `gelbe-tonne`, `silofolien`). Die aktuell verfügbaren Schlüssel stehen im
Plugin unter **Einbindung in Loxone** in der Tabelle bzw. im JSON-Feld `waste_types[].key`.

**Beispiele für die Visualisierung:**

- **Tage bis zur Abholung** (`value=days`) als numerischen Virtuellen Eingang verwenden und z. B. mit
  einem Status-Baustein farbig darstellen (0 = heute, 1 = morgen, -1 = kein Termin veröffentlicht).
- **Datum** (`value=date_de`) oder **Anzeige** (`value=display`) als Text-Virtuelleneingang für die
  Anzeige auf der Kachel verwenden.
- **Nächste Abholung** (`waste=all&value=summary` oder `value=display`) eignet sich für eine
  Sammelanzeige „Nächste Abholung“.
- Über `n=2`, `n=3`, ... lassen sich weitere Termine abfragen, z. B. `value=date_de&n=2`.

### API-Referenz

`GET api.php`

| Parameter | Werte | Bedeutung |
| --- | --- | --- |
| `waste` | Schlüssel oder Name einer Abfallart, `all` / leer | Ohne Angabe werden alle Abfallarten geliefert. Groß-/Kleinschreibung und Bindestriche sind egal (`gelber-sack` = `gelbersack` = `Gelber Sack`). |
| `value` | `days`, `days_text`, `date`, `date_de`, `date_short`, `weekday`, `display`, `name`, `key`, `interval`, `count`, `summary` | Nur bei `value` wird `text/plain` geliefert. Ohne `value` (oder mit `format=json`) kommt JSON. |
| `n` | `1` (Standard), `2`, `3`, ... | Wählt den n-ten anstehenden Termin der Abfallart (bzw. bei `waste=all` den n-ten Termin insgesamt). |
| `waste=all` | zusätzlich `next_days`, `next_date`, `next_date_de`, `next_weekday`, `next_waste`, `next_waste_key`, `next_display`, `updated_at`, `updated_ts`, `today`, `address` | Werte für die nächste Abholung insgesamt. |
| `format` | `json`, `text` | Erzwingt JSON bzw. Text. `format=json` ignoriert `value`. |

Wichtige Bedeutungen:

- `days`: ganze Zahl der Tage bis zum Termin relativ zu heute (0 = heute, 1 = morgen, `-1` = kein Termin)
- `date`: ISO-Datum `JJJJ-MM-TT`; `date_de`: `TT.MM.JJJJ`; `date_short`: `TT.MM.`
- `display`: z. B. `Restabfall in 5 Tagen (29.12.2026)`, bei heute `Restabfall heute (29.12.2026)`
- `summary`: `Nächste Abholung: ...` bzw. `Keine Abholtermine verfügbar.`
- `count`: Anzahl der zukünftigen Termine (der Abfallart bzw. insgesamt)
- `stale`: im JSON `true`, wenn die Daten älter als 48 Stunden sind

Fehlerfälle: unbekannte Abfallart → HTTP 404, unbekannter `value` → HTTP 400, noch keine Daten → HTTP 503.
Bei `value=days`/`next_days` ohne Daten wird `-1` geliefert.

## Wie es funktioniert

1. `bin/update.py` ruft die allgemeine Abfrageseite mit einer eigenen Cookie-Session auf.
2. Aus dem Formular werden Bezirk, die AJAX-URLs und die TYPO3-Formularfelder (inkl. `__trustedProperties`) gelesen.
3. Bezirk, Ort, Straße und Hausnummer werden über die AJAX-Endpunkte (`ajaxGetCities`, `ajaxGetStreets`,
   `ajaxGetHouseNumbers`) aufgelöst. Schreibweisen mit `Sankt` / `St.` werden normalisiert;
   eindeutige Teilstrings werden akzeptiert, Tippfehler führen zu Vorschlägen.
4. Die Standortauswahl wird per `ajaxChooseLocation` in der Session gespeichert. Die allgemeine Seite
   antwortet mit einer Weiterleitung auf die Bezirksseite (`.../rohrbach/module/...` usw.); das Plugin
   folgt dieser Weiterleitung und ruft die Bezirksseite mit derselben Session ab.
5. Die Kalenderzeilen `row1-*` (Abfallart), `row2-*` (Datum) und `row3-*` (Intervall) werden ausgewertet.
   Die Quelle kennt dabei drei Auswahlmodi: echte Rhythmus-Optionen (z. B. 2-/4-/wöchentlich),
   `Standard` (alle Zeilen, keine Auswahl nötig) und `Niemals`. Das Plugin bildet alle drei korrekt ab.
6. Die Termine werden atomar nach `data.json` geschrieben, der letzte Lauf nach `status.json`.
   Zusätzlich wird `next.html` im öffentlichen Plugin-Verzeichnis neu erzeugt. Bei Fehlern bleiben
   die alten Termine und die alte `next.html` unverändert.
7. `cron/cron.hourly` startet `update.py --if-stale-hours 6`; dadurch wird höchstens alle 6 Stunden
   tatsächlich abgerufen (auch nach einem fehlgeschlagenen Versuch wird erst nach 6 Stunden erneut versucht).
   Die Oberfläche kann jederzeit manuell aktualisieren.

## Sprache

Die Oberfläche wird über `LBSystem::readlanguage("language.ini")` geladen und folgt damit der in
LoxBerry eingestellten Sprache. Die Texte liegen in `templates/lang/language_de.ini` (Deutsch) und
`templates/lang/language_en.ini` (Englisch); Englisch dient zugleich als Fallback für andere
Spracheinstellungen. Die Hilfe wird ebenso über `help_de.ini` / `help_en.ini` übersetzt.

Die API-Anzeigetexte (`value=display`, `value=summary`) und die statische Seite `next.html` sind
bewusst deutsch, weil auch die Inhalte der Quelle (Abfallarten, Straßen, Hinweise) deutsch sind.

## Datenschutz und Hinweise

- Die Adresse wird ausschließlich lokal in `config.json` gespeichert und an die Quellwebsite übermittelt,
  um den Abholkalender abzurufen. Es gibt keinen zentralen Dienst des Plugin-Autors.
- Die Seiten `api.php` und `next.html` unter `/plugins/muellabfuhr_ooe/` sind **ohne Passwort** im lokalen
  Netz erreichbar; sie enthalten auch die konfigurierte Adresse (Straße, Hausnummer, Ort, Bezirk).
  Bei Bedarf den Zugriff auf das LoxBerry-Webinterface bzw. Netzwerk beschränken.
- Die Termine stammen von der öffentlichen Website der OÖ Umwelt Verbände. Es besteht keine Verbindung
  zu den OÖ Umwelt Verbänden; Änderungen an der Website können Anpassungen am Plugin erforderlich machen.

## Fehlerbehebung

| Problem | Lösung |
| --- | --- |
| „Ort … wurde nicht gefunden“ | Bezirk und Schreibweise prüfen; die Fehlermeldung nennt ähnliche Orte. |
| „Straße … nicht gefunden“ | Straße ohne Zusätze prüfen; Vorschläge in der Meldung beachten. |
| „Hausnummer … nicht gefunden“ | Die Quelle führt nicht jede Hausnummer; verfügbare Nummern werden als Vorschläge genannt. |
| „Für den Bezirk Linz/Steyr verweist die Quelle auf eine externe Seite“ | Linz und Steyr werden von der OÖ-Website an eigene Unternehmen weitergeleitet und von diesem Plugin nicht unterstützt. |
| „Die Quelle meldet: Die Abholtermine sind derzeit nicht verfügbar“ | Für diese Adresse veröffentlicht die Quelle aktuell keinen Kalender (z. B. in Teilen des Bezirks Freistadt). Im Quell-Link prüfen. |
| `value=days` liefert `-1` | Für diese Abfallart ist kein zukünftiger Termin veröffentlicht. |
| Daten veraltet / letzter Abruf fehlgeschlagen | Internetverbindung des LoxBerrys prüfen; im Plugin **Nur aktualisieren** drücken; Logmeldungen unten im Plugin ansehen. |
| Loxone zeigt alten Wert | Abfragezyklus des Virtuellen Eingangs und URL prüfen; URL im Browser testen. |
| WebPage-Baustein zeigt alte Termine | Im Plugin aktualisieren oder Cronjob abwarten; `next.html` wird bei jeder Aktualisierung neu erzeugt. |

## Update und Deinstallation

- **Update:** Neue ZIP-Datei in LoxBerry installieren. `preupgrade.sh` sichert `config.json`, `data.json`
  und `status.json`; `postupgrade.sh` stellt sie wieder her und erzeugt `next.html` neu. Die vorhandene
  Adresse wird also nicht überschrieben.
- **Deinstallation:** Über die LoxBerry-Plugin-Verwaltung. Cronjob, Plugin-Dateien, Konfiguration und
  Daten werden dabei von LoxBerry entfernt.

## Entwicklung und Tests

```bash
# Python-Tests der Parser-, Intervall- und HTML-Logik
python3 tests/test_update.py

# PHP-Syntaxprüfung
php -l webfrontend/htmlauth/index.php
php -l webfrontend/html/api.php
php -l templates/index.php

# Icons neu erzeugen (optional)
python3 tests/make_icons.py

# Installierbare ZIP bauen
python3 tests/build_zip.py
```

Getestet wurde die Logik mit der Live-Website und verschiedenen Adressen in mehreren Bezirken
(u. a. Rohrbach, Grieskirchen, Perg, Ried im Innkreis, Urfahr-Umgebung, Braunau am Inn, Wels),
PHP 7.4/8.2/8.4 und Python 3.11/3.13. Der Autor in `plugin.cfg` ist ein
Platzhalter und kann vor der ersten eigenen Veröffentlichung angepasst werden (danach nicht mehr ändern,
weil LoxBerry Plugins darüber identifiziert).

### Verzeichnisstruktur

```text
plugin.cfg                 Plugin-Metadaten (Name, Version, Mindest-LoxBerry-Version)
config/config.json         leere Standardkonfiguration (Adresse wird im Plugin eingegeben)
bin/update.py              Abruf, Auflösung, Kalenderparser, next.html-Erzeugung, Cron-Logik
cron/cron.hourly           stündlicher Cronjob (tatsächlicher Abruf max. alle 6 h)
postinstall.sh             erste Terminabfrage nach Installation
preupgrade.sh              Backup von Konfiguration und Terminen vor Update
postupgrade.sh             Wiederherstellung nach Update inkl. next.html
icons/                     icon.svg und icon_64/128/256/512.png
templates/index.php        Weboberfläche
templates/lang/            Sprachdateien (language_de/en.ini, help_de/en.ini)
templates/help/help.html   Hilfe-Vorlage (übersetzt über help_de/en.ini)
webfrontend/htmlauth/      geschützte Oberfläche (index.php)
webfrontend/html/          öffentliche API (api.php), next.html, Info-Seite
tests/                     lokale Tests, Mocks und Build-Skripte (nicht Teil der ZIP)
```
