"""Ligne de commande, appelée par Symfony (App\\Scan) :

    python -m tickly_scanner --layout mise-en-page.json --seed 1234 --exam 42 scan.pdf [photo.jpg …]

Écrit sur la sortie standard un JSON : une entrée par page scannée, dans l'ordre des fichiers.
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import cv2
import numpy as np
import pymupdf

from .layout import Layout
from .read import read_page, student_number

SCAN_DPI = 200


def pages_of(path: Path):
    """Images en niveaux de gris des pages d'un PDF, ou d'une image seule."""
    if path.suffix.lower() == ".pdf":
        with pymupdf.open(path) as document:
            for number, page in enumerate(document, start=1):
                pixmap = page.get_pixmap(dpi=SCAN_DPI, colorspace=pymupdf.csGRAY)
                yield number, np.frombuffer(pixmap.samples, dtype=np.uint8).reshape(pixmap.height, pixmap.width).copy()
        return
    image = cv2.imread(str(path), cv2.IMREAD_GRAYSCALE)
    if image is None:
        raise ValueError(f"Image illisible : {path.name}")
    yield 1, image


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="tickly_scanner", description="Lit des copies Tickly scannées.")
    parser.add_argument("--layout", type=Path, required=True)
    parser.add_argument("--seed", type=int, required=True)
    parser.add_argument("--exam", type=int, required=True)
    parser.add_argument("files", type=Path, nargs="+")
    args = parser.parse_args(argv)

    layout = Layout.load(args.layout)
    results = []
    for path in args.files:
        for number, image in pages_of(path):
            result = read_page(image, layout, args.seed, args.exam)
            if result.get("boxes"):
                result["studentNumber"] = student_number(result["boxes"])
            results.append({"file": path.name, "filePage": number, **result})
    json.dump({"pages": results}, sys.stdout, ensure_ascii=False)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
