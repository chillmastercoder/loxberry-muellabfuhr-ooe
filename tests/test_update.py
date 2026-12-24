#!/usr/bin/env python3
"""Kleine Tests für die Parser- und Zuordnungslogik von bin/update.py."""

import datetime as dt
import importlib.util
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("muell_update", ROOT / "bin" / "update.py")
update = importlib.util.module_from_spec(spec)
spec.loader.exec_module(update)


def row(col, idx, value, classes="", date_raw=None):
    attrs = {
        "id": "row%d-%d" % (col, idx),
        "data-value": date_raw if date_raw is not None else value,
        "class": classes,
    }
    columns[col][idx] = attrs


class ParserTests(unittest.TestCase):
    def test_fold_and_house(self):
        self.assertEqual(update.fold("Sankt Musterort"), update.fold("St. Musterort"))
        self.assertEqual(update.fold("Muster-Berg"), update.fold("Muster Berg"))
        self.assertEqual(update.fold_house(" 31 A "), "31a")
        self.assertEqual(update.slugify("Gelber Sack"), "gelber-sack")
        self.assertEqual(update.slugify("Müll / Rest"), "muell-rest")

    def test_match_item(self):
        items = [{"value": "1", "title": "Musterweg"}, {"value": "2", "title": "Bergweg"}]
        self.assertEqual(update.match_item(items, "musterweg", "Straße")["value"], "1")
        self.assertEqual(update.match_item(items, "Muster", "Straße")["value"], "1")
        with self.assertRaises(update.FetchError):
            update.match_item(items, "Kirchweg", "Straße")
        try:
            update.match_item(items, "Musterwge", "Straße")
            self.fail("Tippfehler sollte nicht automatisch zugeordnet werden")
        except update.FetchError as exc:
            self.assertIn("Musterweg", str(exc))

    def test_parse_js_var(self):
        text = "var ajaxCityUrl = 'https://example.test/a?x=1&amp;y=2';\nvar foo = 1;"
        self.assertEqual(update.parse_js_var(text, "ajaxCityUrl"), "https://example.test/a?x=1&y=2")

    def test_interval_selection_and_default(self):
        global columns
        columns = {1: {}, 2: {}, 3: {}}
        # Zeile 1: Restabfall 2-wöchentlich (o226)
        row(1, 1, "Restabfall", "waste-type-t430 interval-type-o226")
        row(2, 1, "07.01.2027")
        row(3, 1, "2-wöchentlich")
        # Zeile 2: Restabfall 4-wöchentlich (o225)
        row(1, 2, "Restabfall", "waste-type-t430 interval-type-o225")
        row(2, 2, "21.01.2027")
        row(3, 2, "4-wöchentlich")
        # Zeile 3: Bioabfall wöchentlich
        row(1, 3, "Bioabfall", "waste-type-t432 interval-type-o393")
        row(2, 3, "05.01.2027")
        row(3, 3, "wöchentlich")
        selects = {
            "type-selector-t430": [
                {"value": "o226", "title": "2-wöchentlich"},
                {"value": "o225", "title": "4-wöchentlich"},
                {"value": "-2", "title": "Niemals"},
            ],
            "type-selector-t432": [
                {"value": "o393", "title": "wöchentlich"},
                {"value": "-2", "title": "Niemals"},
            ],
        }
        default = {w["name"]: w for w in update.extract_waste_types(columns, selects)}
        self.assertEqual(default["Restabfall"]["interval"], "2-wöchentlich")
        self.assertEqual(default["Restabfall"]["dates"], ["2027-01-07"])
        self.assertEqual(default["Restabfall"]["available_intervals"], ["2-wöchentlich", "4-wöchentlich"])
        self.assertEqual(default["Bioabfall"]["dates"], ["2027-01-05"])

        chosen = {
            w["name"]: w
            for w in update.extract_waste_types(
                columns, selects, selected_intervals={"restabfall": "4-wöchentlich"}
            )
        }
        self.assertEqual(chosen["Restabfall"]["interval"], "4-wöchentlich")
        self.assertEqual(chosen["Restabfall"]["dates"], ["2027-01-21"])

    def test_calendar_tag_parsing(self):
        page = (
            '<div data-value="Restabfall" id="row1-7" class="col1 waste-type-t430 interval-type-o226">x</div>'
            '<div id="row2-7" data-value="07.01.2027" class="x">x</div>'
            '<div data-value="2-wöchentlich" id="row3-7" class="x">x</div>'
        )
        cols = update.parse_calendar(page)
        self.assertEqual(cols[1][7]["data-value"], "Restabfall")
        self.assertEqual(cols[2][7]["data-value"], "07.01.2027")
        self.assertEqual(cols[3][7]["data-value"], "2-wöchentlich")

    def test_standard_mode_keeps_all_rows(self):
        global columns
        columns = {1: {}, 2: {}, 3: {}}
        row(1, 1, "Restabfall", "waste-type-t430 interval-type-o100")
        row(2, 1, "07.01.2027")
        row(3, 1, "zum angegebenem Datum")
        row(1, 2, "Restabfall", "waste-type-t430 interval-type-o101")
        row(2, 2, "21.01.2027")
        row(3, 2, "zum angegebenem Datum")
        selects = {
            "type-selector-t430": [
                {"value": "-1", "title": "Standard"},
                {"value": "-2", "title": "Niemals"},
            ]
        }
        wastes = update.extract_waste_types(columns, selects)
        self.assertEqual(len(wastes), 1)
        self.assertEqual(wastes[0]["interval"], "Standard")
        self.assertEqual(wastes[0]["available_intervals"], [])
        self.assertEqual(wastes[0]["dates"], ["2027-01-07", "2027-01-21"])

    def test_generic_interval_title_becomes_standard(self):
        global columns
        columns = {1: {}, 2: {}, 3: {}}
        row(1, 1, "Bioabfall", "waste-type-t432 interval-type-o200")
        row(2, 1, "04.01.2027")
        row(3, 1, "zum angegebenen Datum")
        selects = {
            "type-selector-t432": [
                {"value": "o200", "title": "zum angegebenen Datum"},
                {"value": "-2", "title": "Niemals"},
            ]
        }
        wastes = update.extract_waste_types(columns, selects)
        self.assertEqual(wastes[0]["interval"], "Standard")
        self.assertEqual(wastes[0]["available_intervals"], ["Standard"])
        self.assertEqual(wastes[0]["dates"], ["2027-01-04"])

    def test_render_next_html(self):
        data = {
            "updated_at": "2026-12-24T15:10:00+01:00",
            "address": {"display": "Musterweg 1, Musterort (Bezirk Muster)"},
            "waste_types": [
                {"key": "restabfall", "name": "Restabfall", "dates": ["2026-12-24", "2026-12-29"]},
                {"key": "gelber-sack", "name": "Gelber <Sack>", "dates": ["2026-12-30"]},
            ],
        }
        now = dt.datetime(2026, 12, 24, 15, 0, tzinfo=dt.timezone(dt.timedelta(hours=1)))
        html = update.render_next_html(data, now=now)
        self.assertIn("Nächste Abholungen", html)
        self.assertIn("Musterweg 1, Musterort (Bezirk Muster)", html)
        self.assertIn("Restabfall", html)
        self.assertIn("heute", html)
        self.assertIn("in 5 Tagen", html)
        self.assertIn("29.12.2026", html)
        self.assertIn("Gelber &lt;Sack&gt;", html)
        self.assertIn("24.12.2026 15:10", html)
        self.assertNotIn("mr-rel\">in 0 Tagen", html)
        self.assertIn("Noch keine Abholtermine geladen.", update.render_next_html(None, now=now))


if __name__ == "__main__":
    unittest.main(verbosity=2)
