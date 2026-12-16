#!/usr/bin/env python3
"""Build a labelled contact sheet from screenshots.

Usage: bin/contact-sheet.py OUT.png IMAGE [IMAGE ...]

Two columns, each image captioned with its file name, so the whole set can be
reviewed in one picture. Requires Pillow.
"""
import sys
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

FONT_PATHS = [
    "/System/Library/Fonts/Supplemental/Arial.ttf",
    "/System/Library/Fonts/Helvetica.ttc",
]


def font(size):
    for candidate in FONT_PATHS:
        if Path(candidate).exists():
            return ImageFont.truetype(candidate, size)
    return ImageFont.load_default()


def main(argv):
    if len(argv) < 3:
        raise SystemExit(__doc__)
    out = Path(argv[1])
    files = [Path(p) for p in argv[2:]]
    cols = 2
    thumb_w = 900
    pad = 24
    label_h = 34
    shots = []
    for path in files:
        img = Image.open(path).convert("RGB")
        ratio = thumb_w / img.width
        img = img.resize((thumb_w, max(1, int(img.height * ratio))), Image.LANCZOS)
        shots.append((path.name, img))

    rows = (len(shots) + cols - 1) // cols
    row_heights = []
    for r in range(rows):
        chunk = shots[r * cols:(r + 1) * cols]
        row_heights.append(max(i.height for _, i in chunk))

    width = cols * thumb_w + (cols + 1) * pad
    height = sum(row_heights) + rows * (label_h + pad) + pad
    sheet = Image.new("RGB", (width, height), (240, 240, 241))
    draw = ImageDraw.Draw(sheet)
    caption_font = font(20)

    y = pad
    for r in range(rows):
        chunk = shots[r * cols:(r + 1) * cols]
        for c, (name, img) in enumerate(chunk):
            x = pad + c * (thumb_w + pad)
            draw.text((x, y), name, fill=(28, 33, 39), font=caption_font)
            sheet.paste(img, (x, y + label_h))
        y += label_h + row_heights[r] + pad

    sheet.save(out, optimize=True)
    print(f"{out} {sheet.width}x{sheet.height} {out.stat().st_size} bytes")


if __name__ == "__main__":
    main(sys.argv)
