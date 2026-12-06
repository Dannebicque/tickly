"""Lecture de fichiers déposés : PDF du copieur ou photos, page par page."""

from __future__ import annotations

from pathlib import Path
from typing import Any, Iterator

import cv2
import numpy as np
import pymupdf

from .layout import Layout
from .read import read_page, student_number

SCAN_DPI = 200


class UnreadableFile(ValueError):
    """Fichier qui n'est ni un PDF ni une image lisible."""


def pages_of(path: Path) -> Iterator[tuple[int, np.ndarray]]:
    """Images en niveaux de gris des pages d'un PDF, ou d'une image seule."""
    if path.suffix.lower() == ".pdf":
        try:
            document = pymupdf.open(path)
        except Exception as error:  # PDF abîmé ou tronqué
            raise UnreadableFile(f"PDF illisible : {path.name}") from error
        with document:
            for number, page in enumerate(document, start=1):
                pixmap = page.get_pixmap(dpi=SCAN_DPI, colorspace=pymupdf.csGRAY)
                yield number, np.frombuffer(pixmap.samples, dtype=np.uint8).reshape(pixmap.height, pixmap.width).copy()
        return
    image = cv2.imread(str(path), cv2.IMREAD_GRAYSCALE)
    if image is None:
        raise UnreadableFile(f"Image illisible : {path.name}")
    yield 1, image


def read_files(layout: Layout, seed: int, exam: int, files: list[Path]) -> list[dict[str, Any]]:
    """Une entrée par page, dans l'ordre des fichiers."""
    results = []
    for path in files:
        for number, image in pages_of(path):
            result = read_page(image, layout, seed, exam)
            if result.get("boxes"):
                result["studentNumber"] = student_number(result["boxes"])
            results.append({"file": path.name, "filePage": number, **result})
    return results
