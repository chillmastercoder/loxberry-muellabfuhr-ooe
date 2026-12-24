#!/usr/bin/env python3
"""Erzeugt die Plugin-Icons (SVG-Stil) als PNG in 64, 128, 256 und 512 px."""
import math
import struct
import zlib
from pathlib import Path

GREEN = (39, 126, 65)
WHITE = (255, 255, 255)


def in_rounded_rect(x, y, x0, y0, x1, y1, r):
    if x < x0 or x > x1 or y < y0 or y > y1:
        return False
    cx = min(max(x, x0 + r), x1 - r)
    cy = min(max(y, y0 + r), y1 - r)
    return (x - cx) ** 2 + (y - cy) ** 2 <= r * r + 1e-9


def color_at(x, y):
    # Hintergrund: abgerundetes Quadrat
    if in_rounded_rect(x, y, 16, 16, 496, 496, 104):
        # Henkel
        if in_rounded_rect(x, y, 220, 106, 292, 165, 16):
            return WHITE
        # Deckel
        if in_rounded_rect(x, y, 146, 154, 366, 203, 17):
            return WHITE
        # Tonne (leicht konisch, unten abgerundet)
        if 226 <= y <= 432:
            halfw = 78 - 12 * (y - 226) / (432 - 226)
            r = 44
            if y <= 432 - r:
                halfw_eff = halfw
            else:
                dy = y - (432 - r)
                halfw_eff = halfw - r + math.sqrt(max(0.0, r * r - dy * dy))
            if abs(x - 256) <= halfw_eff:
                # zwei grüne Rippen
                if in_rounded_rect(x, y, 222, 278, 242, 386, 9):
                    return GREEN
                if in_rounded_rect(x, y, 270, 278, 290, 386, 9):
                    return GREEN
                return WHITE
        return GREEN
    return (0, 0, 0, 0)


def render(size):
    ss = 4
    rows = []
    step = 512.0 / size
    sub = step / ss
    inv = 1.0 / (ss * ss)
    for py in range(size):
        row = bytearray()
        base_y = py * step
        for px in range(size):
            base_x = px * step
            r = g = b = a = 0.0
            for sy in range(ss):
                y = base_y + (sy + 0.5) * sub
                for sx in range(ss):
                    x = base_x + (sx + 0.5) * sub
                    c = color_at(x, y)
                    if len(c) == 4:
                        cr, cg, cb, ca = c
                    else:
                        cr, cg, cb = c
                        ca = 255
                    r += cr * ca
                    g += cg * ca
                    b += cb * ca
                    a += ca
            if a <= 0:
                row += b"\x00\x00\x00\x00"
            else:
                row += bytes((
                    int(round(r / a)),
                    int(round(g / a)),
                    int(round(b / a)),
                    int(round(a * inv)),
                ))
        rows.append(bytes(row))
    raw = b"".join(b"\x00" + row for row in rows)
    return raw


def write_png(path, size, raw):
    def chunk(kind, data):
        body = kind + data
        return struct.pack(">I", len(data)) + body + struct.pack(">I", zlib.crc32(body) & 0xFFFFFFFF)

    ihdr = struct.pack(">IIBBBBB", size, size, 8, 6, 0, 0, 0)
    png = b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", ihdr) + chunk(b"IDAT", zlib.compress(raw, 9)) + chunk(b"IEND", b"")
    Path(path).write_bytes(png)


def main():
    out = Path(__file__).resolve().parent.parent / "icons"
    out.mkdir(exist_ok=True)
    for size in (64, 128, 256, 512):
        write_png(out / ("icon_%d.png" % size), size, render(size))
        print("icon_%d.png" % size)


if __name__ == "__main__":
    main()
