#!/usr/bin/env python3
"""Inspect real synthetic WooCommerce PDF fixtures: geometry, text and raster contrast."""
from pathlib import Path
import re
import subprocess
import sys
import xml.etree.ElementTree as ET

POINTS_PER_MM = 72 / 25.4
DPI = 144

FIXTURES = {
    "match-normal": ("Bjørnevatn", "Synthetic visitor", "Test Person"),
    "match-long": (
        "Bjørnevatn Hesseng Kirkenes Idrettslag Fotballforening",
        "Nordlys Fotballklubb Sør Varanger Idrettsforening Senior",
        "Alexandria Kristine Østergård",
    ),
}


def verify(path, expected):
    xml = subprocess.check_output(["pdftotext", "-bbox", "-enc", "UTF-8", str(path), "-"])
    pages = ET.fromstring(xml).findall(".//{*}page")
    assert len(pages) == 1, path.name
    page = pages[0]
    assert abs(float(page.attrib["width"]) / POINTS_PER_MM - 175) < 0.1
    assert abs(float(page.attrib["height"]) / POINTS_PER_MM - 100) < 0.1
    words = [
        (word.text, *(float(word.attrib[key]) / POINTS_PER_MM
                      for key in ("xMin", "yMin", "xMax", "yMax")))
        for word in page.findall(".//{*}word")
    ]
    prefix = path.with_suffix("")
    subprocess.run(["pdftoppm", "-r", str(DPI), "-singlefile", str(path), str(prefix)], check=True)
    ppm = prefix.with_suffix(".ppm")
    magic, dimensions, depth, pixels = ppm.read_bytes().split(b"\n", 3)
    assert magic == b"P6" and depth == b"255"
    width, height = map(int, dimensions.split())
    assert len(pixels) == width * height * 3

    def color_count(bounds, color):
        _, x0, y0, x1, y1 = bounds
        scale = DPI / 25.4
        count = 0
        for y in range(max(0, int(y0 * scale)), min(height, int(y1 * scale) + 1)):
            for x in range(max(0, int(x0 * scale)), min(width, int(x1 * scale) + 1)):
                i = (y * width + x) * 3
                r, g, b = pixels[i:i + 3]
                count += color(r, g, b)
        return count

    # Text is printed in distinct left-hand regions; the background is raster art.
    regions = [
        (33, 53.5, expected[0], lambda r, g, b: min(r, g, b) >= 225),
        (53.5, 69, expected[1], lambda r, g, b: min(r, g, b) >= 225),
        (69, 78.5, None, lambda r, g, b: r >= 220 and g >= 180 and b <= 90),
        (83.25, 92.5, expected[2], lambda r, g, b: r < 40 and g < 65 and 45 < b < 130),
    ]
    for top, bottom, label, color in regions:
        selection = [word for word in words if word[1] < 110 and top <= (word[2] + word[4]) / 2 < bottom]
        assert selection, (path.name, top, "missing text")
        extracted = " ".join(word[0] for word in selection)
        if label is None:
            assert re.fullmatch(r"\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}", extracted), extracted
        else:
            assert extracted == label, (path.name, extracted, label)
        for word in selection:
            assert word[1] >= 11 and word[3] <= 110, (path.name, word, "horizontal overflow")
            assert word[2] >= top - 0.25 and word[4] <= bottom + 0.25, (path.name, word, "vertical overlap")
            assert color_count(word, color) >= 4, (path.name, word, "unexpected raster text color")
    print(f"{path.name}: extracted names/date, text bounds and rendered colors passed")


if __name__ == "__main__":
    directory = Path(sys.argv[1])
    for name, expected in FIXTURES.items():
        verify(directory / f"{name}.pdf", expected)
