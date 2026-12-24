#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Müllabfuhr Oberösterreich - Abfuhrtermine von ooe-umweltverbaende.at abrufen.

Das Skript löst die Adresse (Bezirk -> Ort -> Straße -> Hausnummer) über die
AJAX-Endpunkte der Website auf, speichert die Standortauswahl in der
TYPO3-Session, liest anschließend den persönlichen Abholkalender aus und
schreibt die Termine nach data.json.

Nur Python-Standardbibliothek, kompatibel mit Python 3.7+.
"""

from __future__ import annotations

import argparse
import datetime as dt
import difflib
import fcntl
import html
import html.parser
import json
import os
import re
import ssl
import sys
import tempfile
import time
import unicodedata
import urllib.error
import urllib.parse
import urllib.request
import http.cookiejar
from pathlib import Path

try:  # Python 3.9+
    from zoneinfo import ZoneInfo
except Exception:  # pragma: no cover
    ZoneInfo = None  # type: ignore

DEFAULT_BASE_URL = (
    "https://www.ooe-umweltverbaende.at/allgemein/module/"
    "wann_wird_mein_abfall_abgeholt.html"
)
USER_AGENT = (
    "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 "
    "(KHTML, like Gecko) Chrome/124.0 Safari/537.36 LoxBerry-Muellabfuhr-OOE/2.0"
)
LOCATION_PREFIX = "tx_ecxumweltprofis_pi2"
MAX_LOG_SIZE = 512 * 1024
NEXT_HTML_EVENT_LIMIT = 8
WASTE_COLORS = {
    "restabfall": "#475569",
    "bioabfall": "#2f8f4e",
    "gelber-sack": "#c99700",
    "altpapier": "#2563a6",
    "glas": "#0f8b8d",
    "sperrmuell": "#8b5e3c",
}
MONTHS_SHORT = {
    1: "JAN", 2: "FEB", 3: "MÄR", 4: "APR", 5: "MAI", 6: "JUN",
    7: "JUL", 8: "AUG", 9: "SEP", 10: "OKT", 11: "NOV", 12: "DEZ",
}
WEEKDAYS_DE = {
    1: "Montag", 2: "Dienstag", 3: "Mittwoch", 4: "Donnerstag",
    5: "Freitag", 6: "Samstag", 7: "Sonntag",
}


class FetchError(Exception):
    """Fehler beim Abrufen oder Auswerten der Website."""


def get_timezone():
    if ZoneInfo is not None:
        try:
            return ZoneInfo("Europe/Vienna")
        except Exception:
            pass
    return dt.datetime.now().astimezone().tzinfo


TZ = get_timezone()


def now_local():
    return dt.datetime.now(TZ)


def iso_now():
    return now_local().isoformat(timespec="seconds")


def fold(text):
    """Vergleichsnormalisierung für Orts-, Straßen- und Hausnummern."""
    text = unicodedata.normalize("NFKC", str(text or ""))
    text = text.strip().casefold()
    text = re.sub(r"\bsankt\b", "st.", text)
    text = re.sub(r"[.\-_,/()]+", " ", text)
    text = re.sub(r"\s+", " ", text)
    return text.strip()


def fold_house(text):
    text = unicodedata.normalize("NFKC", str(text or ""))
    return re.sub(r"\s+", "", text.strip().casefold())


def slugify(text):
    text = str(text or "").strip().lower()
    text = (
        text.replace("ä", "ae")
        .replace("ö", "oe")
        .replace("ü", "ue")
        .replace("ß", "ss")
    )
    text = unicodedata.normalize("NFKD", text)
    text = text.encode("ascii", "ignore").decode("ascii").lower()
    text = re.sub(r"[^a-z0-9]+", "-", text).strip("-")
    return text or "abfall"


def resolve_paths(args):
    """Ermittelt config/data/log-Verzeichnisse.

    Im installierten Plugin liegt das Skript unter
    <LBHOMEDIR>/bin/plugins/<pluginordner>/update.py. Daraus werden die
    Verzeichnisse abgeleitet (funktioniert auch bei angehängtem 01/02...).
    Für Tests können die Pfade per Argument überschrieben werden.
    """
    script_dir = Path(__file__).resolve().parent
    home = None
    folder = script_dir.name
    # .../bin/plugins/<folder>/update.py
    if script_dir.parent.name == "plugins" and script_dir.parent.parent.name == "bin":
        home = script_dir.parent.parent.parent
    elif os.environ.get("LBHOMEDIR"):
        home = Path(os.environ["LBHOMEDIR"])

    if args.config_dir:
        config_dir = Path(args.config_dir)
    elif home is not None:
        config_dir = home / "config" / "plugins" / folder
    else:
        config_dir = script_dir.parent / "config"

    if args.data_dir:
        data_dir = Path(args.data_dir)
    elif home is not None:
        data_dir = home / "data" / "plugins" / folder
    else:
        data_dir = script_dir.parent / "data"

    if args.log_dir:
        log_dir = Path(args.log_dir)
    elif home is not None:
        log_dir = home / "log" / "plugins" / folder
    else:
        log_dir = data_dir / "log"

    if getattr(args, "html_out", None):
        html_out = Path(args.html_out)
    elif home is not None:
        html_out = home / "webfrontend" / "html" / "plugins" / folder / "next.html"
    else:
        html_out = data_dir / "next.html"

    return config_dir, data_dir, log_dir, html_out


class Logger:
    def __init__(self, log_dir, quiet=False):
        self.log_dir = Path(log_dir)
        self.logfile = self.log_dir / "update.log"
        self.quiet = quiet
        try:
            self.log_dir.mkdir(parents=True, exist_ok=True)
        except Exception:
            pass

    def rotate_if_needed(self):
        try:
            if self.logfile.exists() and self.logfile.stat().st_size > MAX_LOG_SIZE:
                data = self.logfile.read_bytes()[-256 * 1024 :]
                lines = data.splitlines()[-500:]
                self.logfile.write_bytes(b"\n".join(lines) + b"\n")
        except Exception:
            pass

    def __call__(self, message, error=False):
        line = "%s %s" % (now_local().strftime("%Y-%m-%d %H:%M:%S"), message)
        if not self.quiet or error:
            stream = sys.stderr if error else sys.stdout
            try:
                print(line, file=stream, flush=True)
            except Exception:
                pass
        try:
            self.rotate_if_needed()
            with open(self.logfile, "a", encoding="utf-8") as fh:
                fh.write(line + "\n")
        except Exception:
            pass


def write_json_atomic(path, obj):
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, tmpname = tempfile.mkstemp(prefix=path.name + ".", suffix=".tmp", dir=str(path.parent))
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as fh:
            json.dump(obj, fh, ensure_ascii=False, indent=2)
            fh.write("\n")
            fh.flush()
            os.fsync(fh.fileno())
        os.chmod(tmpname, 0o644)
        os.replace(tmpname, str(path))
    except Exception:
        try:
            os.unlink(tmpname)
        except Exception:
            pass
        raise


def write_text_atomic(path, text):
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, tmpname = tempfile.mkstemp(prefix=path.name + ".", suffix=".tmp", dir=str(path.parent))
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as fh:
            fh.write(text)
            fh.flush()
            os.fsync(fh.fileno())
        os.chmod(tmpname, 0o644)
        os.replace(tmpname, str(path))
    except Exception:
        try:
            os.unlink(tmpname)
        except Exception:
            pass
        raise


def read_json(path):
    try:
        with open(path, "r", encoding="utf-8") as fh:
            return json.load(fh)
    except Exception:
        return None


NEXT_HTML_CSS = r"""
:root { color-scheme: light; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #f4f7f5; }
body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #1d2b24; line-height: 1.35; -webkit-font-smoothing: antialiased; }
.mr-page { max-width: 760px; margin: 0 auto; padding: 14px 14px 10px; }
.mr-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
.mr-kicker { font-size: 10px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #277e41; margin-bottom: 2px; }
h1 { margin: 0; font-size: 21px; line-height: 1.15; font-weight: 800; color: #1d2b24; }
.mr-addr { margin-top: 3px; color: #5f6f66; font-size: 12.5px; }
.mr-updated { text-align: right; font-size: 10.5px; color: #5f6f66; white-space: nowrap; line-height: 1.3; }
.mr-updated strong { display: block; color: #1d2b24; font-size: 12px; }
.mr-list { display: flex; flex-direction: column; gap: 7px; }
.mr-event { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border: 1px solid #dbe5df; border-radius: 12px; background: #fff; box-shadow: 0 2px 8px rgba(29,43,36,.04); }
.mr-event.is-next { border-color: #a9d6b6; background: #f1f9f3; box-shadow: inset 3px 0 0 #277e41; }
.mr-date { flex: 0 0 46px; width: 46px; border-radius: 9px; overflow: hidden; text-align: center; background: #fff; border: 1px solid #e0e8e3; }
.mr-month { display: block; padding: 2px 0; background: var(--c, #277e41); color: #fff; font-size: 9px; font-weight: 800; letter-spacing: .06em; }
.mr-day { display: block; padding: 2px 0 3px; font-size: 19px; line-height: 1.1; font-weight: 800; color: #1d2b24; }
.mr-body { min-width: 0; flex: 1; }
.mr-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 3px 8px; }
.mr-waste { font-size: 14.5px; font-weight: 800; }
.mr-rel { display: inline-flex; align-items: center; padding: 2px 7px; border-radius: 999px; background: #e8f5ec; color: #1c5e30; font-size: 11px; font-weight: 800; white-space: nowrap; }
.mr-event.is-today .mr-rel { background: #fff0d9; color: #9a4a00; }
.mr-sub { margin-top: 1px; color: #5f6f66; font-size: 11.5px; }
.mr-empty { padding: 20px 14px; border: 1px dashed #cbd8d0; border-radius: 12px; background: #fff; text-align: center; color: #5f6f66; font-size: 13px; }
.mr-foot { margin-top: 9px; color: #6b7a71; font-size: 10.5px; text-align: center; }
@media (max-width: 380px) {
  .mr-page { padding: 10px 9px 8px; }
  h1 { font-size: 18px; }
  .mr-updated { display: none; }
  .mr-event { padding: 7px 8px; gap: 8px; }
  .mr-date { flex-basis: 42px; width: 42px; }
  .mr-day { font-size: 17px; }
  .mr-waste { font-size: 13.5px; }
}
"""


def _esc(value):
    return html.escape(str(value if value is not None else ""), quote=True)


def _relative_days_text(days):
    if days == 0:
        return "heute"
    if days == 1:
        return "morgen"
    if days > 1:
        return "in %d Tagen" % days
    return ""


def render_next_html(data, now=None):
    """Erzeugt die statische Seite für den Loxone-WebPage-Baustein."""
    now = now or now_local()
    today = now.date()
    address_text = ""
    updated_text = ""
    events = []
    order = 0

    if isinstance(data, dict):
        address = data.get("address") if isinstance(data.get("address"), dict) else {}
        address_text = str(address.get("display", "") or "")
        raw_updated = str(data.get("updated_at", "") or "")
        try:
            updated_text = dt.datetime.fromisoformat(raw_updated).strftime("%d.%m.%Y %H:%M")
        except Exception:
            updated_text = raw_updated

        for waste in data.get("waste_types", []) or []:
            if not isinstance(waste, dict):
                continue
            name = str(waste.get("name", "") or "")
            key = str(waste.get("key", "") or slugify(name))
            dates = waste.get("dates", []) or []
            for iso in sorted(set(str(d) for d in dates)):
                try:
                    date_obj = dt.datetime.strptime(iso, "%Y-%m-%d").date()
                except ValueError:
                    continue
                if date_obj < today:
                    continue
                events.append((date_obj, order, name, key))
                order += 1

    events.sort(key=lambda item: (item[0], item[1]))
    total_upcoming = len(events)
    events = events[:NEXT_HTML_EVENT_LIMIT]

    parts = []
    for index, (date_obj, _order, name, key) in enumerate(events):
        days = (date_obj - today).days
        color = WASTE_COLORS.get(key, "#277e41")
        classes = "mr-event"
        if index == 0:
            classes += " is-next"
        if days == 0:
            classes += " is-today"
        parts.append(
            '<div class="{classes}">'
            '<div class="mr-date" style="--c:{color}">'
            '<span class="mr-month">{month}</span>'
            '<span class="mr-day">{day}</span>'
            '</div>'
            '<div class="mr-body">'
            '<div class="mr-top"><span class="mr-waste">{name}</span>'
            '<span class="mr-rel">{rel}</span></div>'
            '<div class="mr-sub">{weekday}, {date_de}</div>'
            '</div>'
            '</div>'.format(
                classes=classes,
                color=_esc(color),
                month=_esc(MONTHS_SHORT.get(date_obj.month, "")),
                day="%02d" % date_obj.day,
                name=_esc(name),
                rel=_esc(_relative_days_text(days)),
                weekday=_esc(WEEKDAYS_DE.get(date_obj.isoweekday(), "")),
                date_de=_esc(date_obj.strftime("%d.%m.%Y")),
            )
        )

    if parts:
        body_html = '<div class="mr-list">' + "".join(parts) + "</div>"
    else:
        body_html = (
            '<div class="mr-empty">'
            + ("Noch keine Abholtermine geladen." if not isinstance(data, dict) else "Derzeit keine Abholtermine verfügbar.")
            + "</div>"
        )

    address_html = ('<div class="mr-addr">%s</div>' % _esc(address_text)) if address_text else ""
    updated_html = (
        '<div class="mr-updated">Stand<strong>%s</strong></div>' % _esc(updated_text)
    ) if updated_text else ""
    foot = "Quelle: ooe-umweltverbaende.at · Müllabfuhr Oberösterreich"
    if total_upcoming > len(events):
        foot += " · %d weitere Termine" % (total_upcoming - len(events))

    return (
        "<!DOCTYPE html>\n"
        '<html lang="de">\n<head>\n'
        '<meta charset="utf-8">\n'
        '<meta name="viewport" content="width=device-width, initial-scale=1">\n'
        '<meta name="robots" content="noindex, nofollow">\n'
        "<title>Nächste Abholungen – Müllabfuhr Oberösterreich</title>\n"
        "<style>" + NEXT_HTML_CSS + "</style>\n"
        "</head>\n<body>\n"
        '<main class="mr-page">\n'
        '  <header class="mr-head">\n'
        '    <div>\n'
        '      <div class="mr-kicker">Müllabfuhr Oberösterreich</div>\n'
        "      <h1>Nächste Abholungen</h1>\n"
        "      " + address_html + "\n"
        "    </div>\n"
        "    " + updated_html + "\n"
        "  </header>\n"
        "  " + body_html + "\n"
        '  <div class="mr-foot">' + _esc(foot) + "</div>\n"
        "</main>\n"
        "</body>\n</html>\n"
    )


def write_next_html(data, html_out, log=None):
    try:
        write_text_atomic(html_out, render_next_html(data))
        if log:
            log("Statische HTML geschrieben: %s" % html_out)
        return True
    except Exception as exc:
        if log:
            log("WARNUNG: Statische HTML konnte nicht geschrieben werden: %s" % exc, error=True)
        return False


class SiteClient:
    """Kleiner HTTP-Client mit Cookie-Jar, Retries und TLS-Prüfung."""

    def __init__(self, base_url, timeout=25):
        self.base_url = base_url
        self.timeout = timeout
        self.cookiejar = http.cookiejar.CookieJar()
        context = ssl.create_default_context()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookiejar),
            urllib.request.HTTPSHandler(context=context),
        )
        self.opener.addheaders = [
            ("User-Agent", USER_AGENT),
            ("Accept", "text/html,application/json;q=0.9,*/*;q=0.8"),
            ("Accept-Language", "de-AT,de;q=0.9,en;q=0.5"),
        ]

    def absolute(self, url):
        return urllib.parse.urljoin(self.base_url, url)

    def _request_once(self, url, data=None, headers=None, method=None):
        url = self.absolute(url)
        req = urllib.request.Request(url, data=data, headers=headers or {}, method=method)
        try:
            with self.opener.open(req, timeout=self.timeout) as resp:
                raw = resp.read()
                charset = resp.headers.get_content_charset() or "utf-8"
                return resp.status, raw.decode(charset, "replace")
        except urllib.error.HTTPError as exc:
            try:
                body = exc.read(2000).decode("utf-8", "replace")
            except Exception:
                body = ""
            raise FetchError("HTTP %s bei %s%s" % (exc.code, url, (": " + body[:300]) if body else ""))
        except urllib.error.URLError as exc:
            raise FetchError("Netzwerkfehler bei %s: %s" % (url, exc.reason))
        except Exception as exc:
            raise FetchError("Fehler bei %s: %s" % (url, exc))

    def request(self, url, data=None, headers=None, method=None, retries=3):
        last_exc = None
        for attempt in range(1, retries + 1):
            try:
                return self._request_once(url, data=data, headers=headers, method=method)
            except FetchError as exc:
                last_exc = exc
                msg = str(exc)
                transient = ("Netzwerkfehler" in msg) or ("HTTP 5" in msg) or ("HTTP 429" in msg)
                if not transient or attempt >= retries:
                    raise
                time.sleep(1.2 * attempt)
        raise last_exc  # pragma: no cover

    def get(self, url, headers=None):
        return self.request(url, headers=headers)

    def post_form(self, url, fields, headers=None):
        data = urllib.parse.urlencode(fields, doseq=True).encode("utf-8")
        hdrs = {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            "X-Requested-With": "XMLHttpRequest",
            "Referer": self.base_url,
        }
        if headers:
            hdrs.update(headers)
        return self.request(url, data=data, headers=hdrs, method="POST")


class LocationFormParser(html.parser.HTMLParser):
    """Liest das Standort-Formular (action, hidden inputs, select-Optionen)."""

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.form_action = None
        self.hidden = {}
        self.selects = {}
        self._in_form = False
        self._form_depth = 0
        self._select = None
        self._option_value = None
        self._option_selected = False
        self._option_text = []

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "form":
            if attrs.get("id") == "choose-location-form":
                self._in_form = True
                self._form_depth = 1
                self.form_action = attrs.get("action")
            elif self._in_form:
                self._form_depth += 1
        if self._in_form and tag == "input":
            if (attrs.get("type") or "").lower() == "hidden" and attrs.get("name"):
                self.hidden[attrs["name"]] = attrs.get("value") or ""
        if tag == "select":
            sid = attrs.get("id")
            if sid in (
                "district-selector",
                "city-selector",
                "street-selector",
                "house-number-selector",
                "month-selector",
            ) or (sid and sid.startswith("type-selector-")):
                self._select = sid
                self.selects[sid] = []
        elif tag == "option" and self._select:
            self._option_value = attrs.get("value") or ""
            self._option_selected = "selected" in attrs
            self._option_text = []

    def handle_data(self, data):
        if self._select and self._option_value is not None:
            self._option_text.append(data)

    def handle_endtag(self, tag):
        if tag == "option" and self._select and self._option_value is not None:
            text = re.sub(r"\s+", " ", "".join(self._option_text)).strip()
            self.selects[self._select].append(
                {"value": self._option_value, "title": text, "selected": self._option_selected}
            )
            self._option_value = None
            self._option_text = []
        elif tag == "select":
            self._select = None
        elif tag == "form" and self._in_form:
            self._form_depth -= 1
            if self._form_depth <= 0:
                self._in_form = False


def parse_js_var(text, name):
    match = re.search(
        r"\bvar\s+" + re.escape(name) + r"\s*=\s*(['\"])(.*?)\1\s*;",
        text,
        flags=re.DOTALL,
    )
    if not match:
        raise FetchError("JavaScript-Variable %s wurde auf der Seite nicht gefunden" % name)
    return html.unescape(match.group(2).strip())


def match_item(items, wanted, kind):
    """Findet einen Eintrag exakt oder per eindeutigem Vorschlag."""
    if not wanted:
        raise FetchError("%s fehlt in der Konfiguration" % kind)
    key_func = fold_house if kind == "Hausnummer" else fold
    wanted_key = key_func(wanted)
    exact = [item for item in items if key_func(item.get("title", "")) == wanted_key]
    if len(exact) == 1:
        return exact[0]
    if len(exact) > 1:
        raise FetchError(
            "%s '%s' ist nicht eindeutig. Bitte präzisieren." % (kind, wanted)
        )

    # Nur bei Orten und Straßen einen eindeutigen Teilstring-Treffer akzeptieren.
    if kind != "Hausnummer":
        partial = [
            item
            for item in items
            if wanted_key
            and (
                wanted_key in key_func(item.get("title", ""))
                or key_func(item.get("title", "")) in wanted_key
            )
        ]
        if len(partial) == 1:
            return partial[0]

    names = [item.get("title", "") for item in items]
    key_to_name = {}
    for item in items:
        key_to_name.setdefault(key_func(item.get("title", "")), item.get("title", ""))
    close = difflib.get_close_matches(wanted_key, list(key_to_name.keys()), n=5, cutoff=0.55)
    suggestions = [key_to_name[k] for k in close]
    hint = ""
    if suggestions:
        hint = " Meinten Sie: " + ", ".join(suggestions) + "?"
    elif kind in ("Ort", "Straße"):
        sample = ", ".join(names[:12])
        if sample:
            hint = " Verfügbare Einträge (Auszug): " + sample
    raise FetchError("%s '%s' wurde nicht gefunden.%s" % (kind, wanted, hint))


def parse_tag_attrs(tag_text):
    attrs = {}
    # Attributname = "Wert" oder 'Wert' oder ohne Wert
    for match in re.finditer(
        r"([A-Za-z_:][-A-Za-z0-9_:.]*)\s*=\s*(?:\"([^\"]*)\"|'([^']*)')",
        tag_text,
    ):
        name = match.group(1).lower()
        value = match.group(2) if match.group(2) is not None else match.group(3)
        attrs[name] = html.unescape(value or "")
    return attrs


def parse_calendar(page_html):
    """Liest die Zeilen row1-<n> (Abfallart), row2-<n> (Datum), row3-<n> (Intervall)."""
    columns = {1: {}, 2: {}, 3: {}}
    for match in re.finditer(r"<div\b[^>]*>", page_html, flags=re.IGNORECASE):
        tag = match.group(0)
        if "row1-" not in tag and "row2-" not in tag and "row3-" not in tag:
            continue
        attrs = parse_tag_attrs(tag)
        id_match = re.fullmatch(r"row([123])-(\d+)", attrs.get("id", "").strip())
        if not id_match:
            continue
        col = int(id_match.group(1))
        idx = int(id_match.group(2))
        columns[col][idx] = attrs
    return columns


def row_interval_id(attrs):
    match = re.search(r"\binterval-type-([A-Za-z0-9]+)\b", attrs.get("class", ""))
    return match.group(1) if match else ""


def interval_display_title(title):
    """Vereinheitlicht nichtssagende Intervall-Bezeichnungen der Quelle."""
    title = re.sub(r"\s+", " ", str(title or "").strip())
    if fold(title) in ("zum angegebenen datum", "zum angegebenem datum", "standard", ""):
        return "Standard"
    return title


def extract_waste_types(columns, selects=None, selected_intervals=None):
    """Gruppiert die Kalenderzeilen nach Abfallart.

    Die Quelle kennt drei Arten von Rhythmus-Auswahlfeldern:
      * echte Optionen (z. B. Restabfall 2-, 4- oder wöchentlich),
      * "-1" / "Standard" (alle Zeilen anzeigen, keine Auswahl nötig),
      * nur "-2" / "Niemals" (keine Termine).

    Bei echten Optionen wird die in der Konfiguration gewählte Option
    verwendet, sonst die erste – genau wie in der Weboberfläche der Quelle.
    """
    selects = selects or {}
    selected_intervals = selected_intervals if isinstance(selected_intervals, dict) else {}
    row1, row2, row3 = columns[1], columns[2], columns[3]

    # Typ-ID (z. B. t430) -> Abfallart anhand der Kalenderzeilen ermitteln.
    type_names = {}
    for attrs in row1.values():
        name = (attrs.get("data-value") or "").strip()
        match = re.search(r"\bwaste-type-(t\d+)\b", attrs.get("class", ""))
        if name and match:
            type_names.setdefault(match.group(1), name)

    plans = {}
    for select_id, options in selects.items():
        if not select_id.startswith("type-selector-"):
            continue
        type_id = select_id[len("type-selector-") :]
        name = type_names.get(type_id)
        if not name:
            continue
        values = [str(opt.get("value", "")).strip() for opt in options]
        standard = any(v == "-1" for v in values)
        real_options = [opt for opt in options if str(opt.get("value", "")).strip() not in ("", "-1", "-2")]
        key = slugify(name)
        wanted = selected_intervals.get(key)
        if wanted is None:
            wanted = selected_intervals.get(name)

        chosen = None
        if real_options:
            mode = "real"
            if wanted:
                for opt in real_options:
                    raw_title = opt.get("title", "")
                    if (
                        str(opt.get("value", "")) == str(wanted)
                        or fold(raw_title) == fold(wanted)
                        or slugify(raw_title) == slugify(wanted)
                        or fold(interval_display_title(raw_title)) == fold(wanted)
                    ):
                        chosen = opt
                        break
            if chosen is None:
                chosen = real_options[0]
        elif standard:
            mode = "standard"
            chosen = {"value": "-1", "title": "Standard"}
        else:
            mode = "none"

        plans[key] = {
            "name": name,
            "options": real_options,
            "selected": chosen,
            "mode": mode,
        }

    grouped = {}
    order = []
    for idx in sorted(row2.keys()):
        date_raw = (row2[idx].get("data-value") or "").strip()
        waste = (row1.get(idx, {}).get("data-value") or "").strip()
        if not date_raw or not waste:
            continue
        try:
            parsed = dt.datetime.strptime(date_raw, "%d.%m.%Y").date()
        except ValueError:
            continue
        key = slugify(waste)
        plan = plans.get(key)
        if plan is not None:
            if plan["mode"] == "none":
                # Nur "Niemals" vorhanden -> keine Termine für diese Abfallart.
                continue
            if plan["mode"] == "real":
                chosen = plan["selected"]
                row_interval = row_interval_id(row1.get(idx, {}))
                if row_interval:
                    if row_interval != str(chosen.get("value", "")):
                        continue
                else:
                    row3_title = (row3.get(idx, {}).get("data-value") or "").strip()
                    if row3_title and (
                        fold(row3_title) != fold(chosen.get("title", ""))
                        and fold(interval_display_title(row3_title)) != fold(interval_display_title(chosen.get("title", "")))
                    ):
                        continue
            # mode == "standard": alle Zeilen übernehmen (entspricht value == -1).

        interval = (row3.get(idx, {}).get("data-value") or "").strip()
        if waste not in grouped:
            grouped[waste] = {"dates": set(), "intervals": []}
            order.append(waste)
        grouped[waste]["dates"].add(parsed.isoformat())
        if interval and interval not in grouped[waste]["intervals"]:
            grouped[waste]["intervals"].append(interval)

    waste_types = []
    used_keys = set()
    for name in order:
        info = grouped[name]
        base_key = slugify(name)
        key = base_key
        counter = 2
        while key in used_keys:
            key = "%s-%d" % (base_key, counter)
            counter += 1
        used_keys.add(key)
        plan = plans.get(base_key)
        if plan is not None and plan["mode"] == "real":
            interval = interval_display_title(plan["selected"].get("title", ""))
            available = []
            for opt in plan["options"]:
                title = interval_display_title(opt.get("title", ""))
                if title and title not in available:
                    available.append(title)
        elif plan is not None and plan["mode"] == "standard":
            interval = "Standard"
            available = []
        else:
            labels = []
            for raw in info["intervals"]:
                label = interval_display_title(raw)
                if label and label not in labels:
                    labels.append(label)
            interval = " / ".join(labels) if labels else "Standard"
            available = []
        waste_types.append(
            {
                "key": key,
                "name": name,
                "interval": interval,
                "available_intervals": available,
                "dates": sorted(info["dates"]),
            }
        )
    return waste_types


def extract_alert_texts(page):
    texts = []
    for match in re.finditer(
        r'<div\b[^>]*class="[^"]*\balert\b[^"]*"[^>]*>(.*?)</div>',
        page,
        flags=re.IGNORECASE | re.DOTALL,
    ):
        text = re.sub(r"<[^>]+>", " ", match.group(1))
        text = html.unescape(text)
        text = re.sub(r"\s+", " ", text).strip()
        if text and text not in texts:
            texts.append(text)
    return texts


def is_source_host(target_url, base_url):
    target_host = (urllib.parse.urlparse(target_url).hostname or "").lower()
    base_host = (urllib.parse.urlparse(base_url).hostname or "").lower()
    if not target_host:
        return False
    if target_host == base_host:
        return True
    # Die Bezirksseiten liegen unter www.ooe-umweltverbaende.at, die
    # allgemeine Seite ggf. auch ohne "www.".
    return (
        target_host.endswith("ooe-umweltverbaende.at")
        and base_host.endswith("ooe-umweltverbaende.at")
    )


def resolve_and_fetch(config, base_url, today, timeout, log):
    client = SiteClient(base_url, timeout=timeout)
    log("Rufe Abfrage-Seite ab: %s" % base_url)
    status, page = client.get(base_url)
    log("Seite geladen (HTTP %s, %d Bytes)" % (status, len(page)))

    parser = LocationFormParser()
    parser.feed(page)
    if not parser.form_action:
        raise FetchError("Standort-Formular wurde auf der Website nicht gefunden")
    if not parser.hidden:
        raise FetchError("Standort-Formular enthält keine erwarteten Formularfelder")

    ajax_city = parse_js_var(page, "ajaxCityUrl")
    ajax_street = parse_js_var(page, "ajaxStreetUrl")
    ajax_house = parse_js_var(page, "ajaxHouseNumberUrl")

    district_wanted = (config.get("district") or "").strip()
    district_items = parser.selects.get("district-selector", [])
    district = match_item(district_items, district_wanted, "Bezirk")
    district_id = str(district["value"])
    log("Bezirk: %s (ID %s)" % (district["title"], district_id))

    # Orte über den AJAX-Endpunkt des Bezirks laden.
    _, body = client.post_form(
        ajax_city,
        {LOCATION_PREFIX + "[district]": district_id},
    )
    cities = parse_json_list(body, "Orte")
    city = match_item(cities, config.get("city", ""), "Ort")
    city_id = str(city["value"] if "value" in city else city["uid"])
    log("Ort: %s (ID %s)" % (city["title"], city_id))

    # Straßen im Ort laden.
    _, body = client.post_form(
        ajax_street,
        {LOCATION_PREFIX + "[city]": city_id},
    )
    streets = parse_json_list(body, "Straßen")
    street = match_item(streets, config.get("street", ""), "Straße")
    street_id = str(street["value"] if "value" in street else street["uid"])
    log("Straße: %s (ID %s)" % (street["title"], street_id))

    # Hausnummern in der Straße laden.
    _, body = client.post_form(
        ajax_house,
        {LOCATION_PREFIX + "[street]": street_id},
    )
    houses = parse_json_list(body, "Hausnummern")
    house = match_item(houses, config.get("house_number", ""), "Hausnummer")
    house_id = str(house["value"] if "value" in house else house["uid"])
    log("Hausnummer: %s (ID %s)" % (house["title"], house_id))

    # Standort in der TYPO3-Session speichern.
    form_data = dict(parser.hidden)
    form_data[LOCATION_PREFIX + "[location][district]"] = district_id
    form_data[LOCATION_PREFIX + "[location][city]"] = city_id
    form_data[LOCATION_PREFIX + "[location][street]"] = street_id
    form_data[LOCATION_PREFIX + "[location][houseNumber]"] = house_id
    log("Speichere Standortauswahl in der Session")
    _, response = client.post_form(parser.form_action, form_data)
    response = (response or "").strip()
    target_url = None
    if response.lower().startswith("redirect:"):
        target = response.split(":", 1)[1].strip()
        if target:
            if not is_source_host(target, base_url):
                raise FetchError(
                    "Für den Bezirk %s verweist die Quelle auf eine externe Seite (%s). "
                    "Linz und Steyr werden auf der OÖ-Website an eigene Unternehmen "
                    "weitergeleitet und von diesem Plugin nicht unterstützt."
                    % (district["title"], target)
                )
            target_url = target

    # Persönlichen Kalender mit derselben Session abrufen. Die allgemeine Seite
    # leitet nach der Standortauswahl auf die Bezirksseite weiter.
    if target_url:
        log("Bezirksseite: %s" % target_url)
        _, calendar_page = client.get(target_url)
    else:
        _, calendar_page = client.get(base_url)

    columns = parse_calendar(calendar_page)
    if not columns[2]:
        alerts = [
            text for text in extract_alert_texts(calendar_page)
            if "auswahl konnte nicht gespeichert" not in text.lower()
        ]
        if alerts:
            raise FetchError("Die Quelle meldet: %s" % alerts[0])
        raise FetchError(
            "Für die gewählte Adresse wurden auf der Quelle keine Abfuhrtermine gefunden."
        )
    cal_parser = LocationFormParser()
    cal_parser.feed(calendar_page)
    waste_types = extract_waste_types(
        columns,
        selects=cal_parser.selects,
        selected_intervals=config.get("intervals"),
    )
    if not waste_types:
        raise FetchError("Es wurden keine Abfuhrtermine für die gewählte Adresse gefunden")
    for waste in waste_types:
        log("Abfallart: %s (%s, %d Termine)" % (
            waste["name"], waste["interval"] or "ohne Rhythmusangabe", len(waste["dates"])
        ))

    now = now_local()
    display = "%s %s, %s" % (street["title"], house["title"], city["title"])
    if fold(city["title"]) != fold(district["title"]):
        display += " (Bezirk %s)" % district["title"]
    address = {
        "district": district["title"],
        "city": city["title"],
        "street": street["title"],
        "house_number": house["title"],
        "display": display,
        "district_id": district_id,
        "city_id": city_id,
        "street_id": street_id,
        "house_number_id": house_id,
    }
    data = {
        "schema": 1,
        "updated_at": now.isoformat(timespec="seconds"),
        "updated_ts": int(now.timestamp()),
        "today_at_update": today.isoformat(),
        "source": base_url,
        "source_resolved": target_url or base_url,
        "address": address,
        "waste_types": waste_types,
    }
    return data


def parse_json_list(body, kind):
    try:
        items = json.loads(body)
    except Exception:
        snippet = (body or "").strip().replace("\n", " ")[:200]
        raise FetchError("%s konnten nicht geladen werden (keine JSON-Antwort: %s)" % (kind, snippet))
    if not isinstance(items, list):
        raise FetchError("%s konnten nicht geladen werden (unerwartetes Antwortformat)" % kind)
    if not items:
        raise FetchError("Keine %s gefunden" % kind)
    # Vereinheitlichen: die Website liefert "uid"; ältere Stände ggf. "value".
    normalized = []
    for item in items:
        if not isinstance(item, dict):
            continue
        entry = dict(item)
        if "value" not in entry and "uid" in entry:
            entry["value"] = entry["uid"]
        normalized.append(entry)
    if not normalized:
        raise FetchError("Keine %s gefunden" % kind)
    return normalized


def config_is_complete(config):
    if not isinstance(config, dict):
        return False
    for field in ("district", "city", "street", "house_number"):
        if not str(config.get(field, "") or "").strip():
            return False
    return True


def main(argv=None):
    argp = argparse.ArgumentParser(description="Müllabfuhr Oberösterreich Termine aktualisieren")
    argp.add_argument("--config-dir", help="Plugin-Konfigurationsverzeichnis (nur für Tests)")
    argp.add_argument("--data-dir", help="Plugin-Datenverzeichnis (nur für Tests)")
    argp.add_argument("--log-dir", help="Plugin-Logverzeichnis (nur für Tests)")
    argp.add_argument("--html-out", help="Zielpfad für die statische next.html (nur für Tests)")
    argp.add_argument("--base-url", default=DEFAULT_BASE_URL, help="Quell-URL")
    argp.add_argument("--today", help="Datum YYYY-MM-DD für Berechnungen (nur für Tests)")
    argp.add_argument("--timeout", type=int, default=25, help="HTTP-Timeout in Sekunden")
    argp.add_argument(
        "--if-stale-hours",
        type=float,
        default=0,
        help="Nur aktualisieren, wenn der letzte Versuch älter als N Stunden ist",
    )
    argp.add_argument(
        "--render-only",
        action="store_true",
        help="Nur die statische HTML aus der vorhandenen data.json neu erzeugen",
    )
    argp.add_argument("--quiet", action="store_true", help="Keine Ausgaben auf STDOUT")
    args = argp.parse_args(argv)

    config_dir, data_dir, log_dir, html_out = resolve_paths(args)
    log = Logger(log_dir, quiet=args.quiet)
    config_file = config_dir / "config.json"
    data_file = data_dir / "data.json"
    status_file = data_dir / "status.json"
    lock_file = data_dir / "update.lock"

    try:
       data_dir.mkdir(parents=True, exist_ok=True)
    except Exception:
        pass

    try:
        if args.today:
            today = dt.datetime.strptime(args.today, "%Y-%m-%d").date()
        else:
            today = now_local().date()
    except ValueError:
        print("Ungültiges Datum für --today (erwartet YYYY-MM-DD)", file=sys.stderr)
        return 2

    try:
        data_dir.mkdir(parents=True, exist_ok=True)
        lock_fh = open(lock_file, "w")
    except Exception as exc:
        print("Kann Datenverzeichnis %s nicht anlegen: %s" % (data_dir, exc), file=sys.stderr)
        return 1

    try:
        fcntl.flock(lock_fh.fileno(), fcntl.LOCK_EX)
        now = now_local()
        now_ts = int(now.timestamp())
        render_now = dt.datetime.combine(today, now.timetz()) if args.today else now

        if args.render_only:
            data = read_json(data_file)
            ok = write_next_html(data, html_out, log)
            if data is None:
                log("Keine data.json vorhanden – Platzhalter-HTML geschrieben.")
            return 0 if ok else 1

        if args.if_stale_hours and args.if_stale_hours > 0:
            old_status = read_json(status_file) or {}
            last_attempt = old_status.get("last_attempt_ts")
            if isinstance(last_attempt, (int, float)) and (now_ts - last_attempt) < args.if_stale_hours * 3600:
                age_min = int((now_ts - last_attempt) / 60)
                log("Keine Aktualisierung nötig (letzter Versuch vor %d Minuten)." % age_min)
                return 0

        old_status = read_json(status_file) or {}

        config = read_json(config_file)
        if not isinstance(config, dict):
            raise FetchError("Konfigurationsdatei %s fehlt oder ist ungültig" % config_file)
        if not config_is_complete(config):
            log("Keine Adresse konfiguriert – Aktualisierung übersprungen. Bitte im Plugin Bezirk, Ort, Straße und Hausnummer eingeben.")
            write_next_html(None, html_out, log)
            return 3

        log("Starte Aktualisierung für Bezirk %s: %s %s, %s" % (
            config.get("district", "?"),
            config.get("street", "?"),
            config.get("house_number", "?"),
            config.get("city", "?"),
        ))
        data = resolve_and_fetch(config, args.base_url, today, args.timeout, log)
        write_json_atomic(data_file, data)

        status = {
            "success": True,
            "message": "Aktualisierung erfolgreich",
            "error": "",
            "last_attempt_at": data["updated_at"],
            "last_attempt_ts": data["updated_ts"],
            "last_success_at": data["updated_at"],
            "last_success_ts": data["updated_ts"],
            "address": data["address"]["display"],
            "waste_count": len(data["waste_types"]),
            "event_count": sum(len(w["dates"]) for w in data["waste_types"]),
        }
        write_json_atomic(status_file, status)
        log(
            "Erfolgreich: %d Abfallarten, %d Termine für %s"
            % (status["waste_count"], status["event_count"], status["address"])
        )
        write_next_html(data, html_out, log)
        return 0
    except FetchError as exc:
        error = str(exc)
        log("FEHLER: " + error, error=True)
        status = {
            "success": False,
            "message": "Aktualisierung fehlgeschlagen",
            "error": error,
            "last_attempt_at": iso_now(),
            "last_attempt_ts": int(time.time()),
            "last_success_at": old_status.get("last_success_at", ""),
            "last_success_ts": old_status.get("last_success_ts", 0),
        }
        try:
            write_json_atomic(status_file, status)
        except Exception:
            pass
        return 1
    except Exception as exc:
        error = "Unerwarteter Fehler: %s" % exc
        log("FEHLER: " + error, error=True)
        status = {
            "success": False,
            "message": "Aktualisierung fehlgeschlagen",
            "error": error,
            "last_attempt_at": iso_now(),
            "last_attempt_ts": int(time.time()),
            "last_success_at": old_status.get("last_success_at", ""),
            "last_success_ts": old_status.get("last_success_ts", 0),
        }
        try:
            write_json_atomic(status_file, status)
        except Exception:
            pass
        return 1
    finally:
        try:
            fcntl.flock(lock_fh.fileno(), fcntl.LOCK_UN)
            lock_fh.close()
        except Exception:
            pass


if __name__ == "__main__":
    sys.exit(main())
