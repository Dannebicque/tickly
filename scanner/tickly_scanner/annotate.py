"""Copies annotées : la page scannée, redressée, avec les corrections par-dessus (PDF A4).

L'application (App\\Grading\\CopyAnnotator) décide quoi dessiner ; ce module ne connaît ni le
barème ni le corrigé. Coordonnées en mm depuis le coin haut gauche de la page, comme les cases.

Formes (``shape``) : ``tick`` (case juste cochée), ``cross`` (case cochée à tort), ``ring``
(bonne réponse oubliée, ou note choisie). Une seule couleur, celle du stylo de correction : la
forme porte le sens, jamais la couleur seule.
"""

from __future__ import annotations

from pathlib import Path
from typing import Any

import cv2
import pymupdf

from .files import UnreadableFile, pages_of
from .page import PAGE_MM, straighten

PT_PER_MM = 72 / 25.4
# --paper-correction de assets/styles/tokens.css
CORRECTION = (0xC0 / 255, 0x26 / 255, 0x1B / 255)


def _pt(value: float) -> float:
    return value * PT_PER_MM


def _page_image(path: Path, number: int):
    for current, image in pages_of(path):
        if current == number:
            page, _ = straighten(image)
            return page if page is not None else cv2.resize(image, (int(PAGE_MM[0] * 8), int(PAGE_MM[1] * 8)))
    raise UnreadableFile(f"Page {number} absente de {path.name}")


def _draw(page: pymupdf.Page, mark: dict[str, Any]) -> None:
    x, y, size = (_pt(float(mark[k])) for k in ("x", "y", "size"))
    rect = pymupdf.Rect(x, y, x + size, y + size)
    shape = mark.get("shape")
    if shape == "tick":
        points = [pymupdf.Point(x + size * 0.15, y + size * 0.55), pymupdf.Point(x + size * 0.42, y + size * 0.85), pymupdf.Point(x + size * 1.05, y - size * 0.1)]
        page.draw_polyline(points, color=CORRECTION, width=1.6)
    elif shape == "cross":
        page.draw_line(rect.tl - (2, 2), rect.br + (2, 2), color=CORRECTION, width=1.6)
        page.draw_line(rect.tr + (2, -2), rect.bl + (-2, 2), color=CORRECTION, width=1.6)
    elif shape == "ring":
        page.draw_oval(pymupdf.Rect(rect.x0 - 3, rect.y0 - 3, rect.x1 + 3, rect.y1 + 3), color=CORRECTION, width=1.4)


def annotate(pages: list[dict[str, Any]], output: Path) -> int:
    """Écrit un PDF : une page par entrée ``{"file", "page", "marks": [...], "texts": [...]}``."""
    document = pymupdf.open()
    for entry in pages:
        image = _page_image(Path(entry["file"]), int(entry["page"]))
        _, png = cv2.imencode(".png", image, [cv2.IMWRITE_PNG_COMPRESSION, 6])
        page = document.new_page(width=_pt(PAGE_MM[0]), height=_pt(PAGE_MM[1]))
        page.insert_image(page.rect, stream=png.tobytes())
        for mark in entry.get("marks", []):
            _draw(page, mark)
        for text in entry.get("texts", []):
            size = float(text.get("size", 11))
            page.insert_text((_pt(float(text["x"])), _pt(float(text["y"]))), str(text["text"]), fontsize=size, fontname="helv", color=CORRECTION)
    output.parent.mkdir(parents=True, exist_ok=True)
    count = document.page_count
    document.save(output, garbage=3, deflate=True)
    document.close()
    return count


def main(argv: list[str] | None = None) -> int:
    """Ligne de commande (sans Docker) : ``python -m tickly_scanner.annotate demande.json``,
    où la demande est ``{"pages": […], "output": …}`` comme pour le service HTTP."""
    import json
    import sys

    args = sys.argv[1:] if argv is None else argv
    if len(args) != 1:
        print("Usage : python -m tickly_scanner.annotate demande.json", file=sys.stderr)
        return 1
    request = json.loads(Path(args[0]).read_text(encoding="utf-8"))
    try:
        count = annotate(request["pages"], Path(request["output"]))
    except UnreadableFile as error:
        print(error, file=sys.stderr)
        return 2
    json.dump({"pages": count}, sys.stdout)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
