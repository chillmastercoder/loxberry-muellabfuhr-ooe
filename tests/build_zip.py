#!/usr/bin/env python3
"""Baut die installierbare LoxBerry-Plugin-ZIP aus dem Repository."""
import os
import stat
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
VERSION = "2.0.2"
OUT_DIR = ROOT / "dist"
OUT_FILE = OUT_DIR / ("muellabfuhr_ooe-%s.zip" % VERSION)

INCLUDE_FILES = [
    "plugin.cfg",
    "README.md",
    "postinstall.sh",
    "preupgrade.sh",
    "postupgrade.sh",
]
INCLUDE_TREES = [
    "bin",
    "config",
    "cron",
    "icons",
    "templates",
    "webfrontend",
]
EXCLUDED_NAMES = {".DS_Store", "__pycache__"}
EXCLUDED_SUFFIXES = {".pyc", ".pyo", ".swp", ".tmp"}


def iter_files():
    for name in INCLUDE_FILES:
        path = ROOT / name
        if not path.is_file():
            raise SystemExit("Fehlende Datei: %s" % path)
        yield path
    for tree in INCLUDE_TREES:
        base = ROOT / tree
        for dirpath, dirnames, filenames in os.walk(base):
            dirnames[:] = sorted(d for d in dirnames if d not in EXCLUDED_NAMES)
            for filename in sorted(filenames):
                if filename in EXCLUDED_NAMES or Path(filename).suffix in EXCLUDED_SUFFIXES:
                    continue
                yield Path(dirpath) / filename


def main():
    OUT_DIR.mkdir(exist_ok=True)
    files = list(iter_files())
    with zipfile.ZipFile(OUT_FILE, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for path in files:
            rel = path.relative_to(ROOT).as_posix()
            info = zipfile.ZipInfo(rel)
            mode = path.stat().st_mode
            # Ausführbarkeit beibehalten, sonst 0644
            info.external_attr = (stat.S_IMODE(mode) | stat.S_IFREG) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            zf.writestr(info, path.read_bytes())
    print("%s (%d Dateien, %.1f KiB)" % (OUT_FILE, len(files), OUT_FILE.stat().st_size / 1024.0))


if __name__ == "__main__":
    main()
