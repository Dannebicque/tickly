"""Lecture d'une page scannée : identification par le QR code, puis cases cochées."""

from __future__ import annotations

from dataclasses import asdict
from typing import Any

import numpy as np

from .boxes import read_box
from .layout import Layout
from .page import ink_threshold, straighten
from .pagecode import parse
from .qr import read_qr


def read_page(
    image: np.ndarray, layout: Layout, seed: int, exam: int, keep_image: bool = False, forced: tuple[int, int] | None = None
) -> dict[str, Any]:
    """Résultat d'une page, sérialisable en JSON (sauf ``_image``, la page redressée, avec ``keep_image``).

    ``forced`` (copie, page) : page rattachée à la main par l'enseignant (dépôt depuis l'accueil),
    lue comme cette page de cette copie sans regarder le QR code, illisible ou inconnu.

    ``status`` :
    - ``ok`` : page identifiée et lue (certaines cases peuvent rester à vérifier) ;
    - ``blank`` : ni QR ni repère, page blanche ou verso ;
    - ``unidentified`` : QR illisible, la page ne peut pas être rattachée à une copie ;
    - ``foreign`` : QR d'une autre épreuve, ou clé qui ne correspond pas ;
    - ``unaligned`` : moins de trois repères, impossible de situer les cases.
    """
    page, markers = straighten(image)
    text = (read_qr(page) if page is not None else None) or read_qr(image)
    result: dict[str, Any] = {"status": "ok", "qr": text, "markers": markers, "copy": None, "page": None}

    if forced is not None:
        if forced[1] > layout.page_count(forced[0]):
            result["status"] = "foreign"
            return result
        result.update(copy=forced[0], page=forced[1], forced=True)
    elif text is None:
        result["status"] = "blank" if markers == 0 else "unidentified"
        return result
    else:
        code = parse(text, seed)
        if code is None or code.exam != exam:
            result["status"] = "foreign"
            return result
        result.update(copy=code.copy, page=code.page)
    copy, number = result["copy"], result["page"]
    if page is None:
        result["status"] = "unaligned"
        return result

    threshold = ink_threshold(page)
    readings = [read_box(page, box, threshold) for box in layout.boxes(copy, number)]
    result["boxes"] = [
        {**{k: v for k, v in asdict(r.box).items() if v is not None}, "fill": r.fill, "state": r.state, "confidence": r.confidence}
        for r in readings
    ]
    result["review"] = _review(result["boxes"])
    if keep_image:
        result["_image"] = page
    # Trois repères seulement : la page est lue, mais avec moins d'assurance
    confidences = [b["confidence"] for b in result["boxes"]] or [1.0]
    result["confidence"] = round(min(confidences) * (1.0 if markers == 4 else 0.8), 2)
    return result


def _review(boxes: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Ce que l'enseignant doit trancher à l'écran de vérification."""
    review = [{"reason": "doubtful", **_where(b)} for b in boxes if b["state"] == "doubtful"]

    # Question à une seule réponse avec plusieurs cases cochées
    single: dict[int, int] = {}
    for b in boxes:
        if b["kind"] == "answer" and b.get("type") == "u" and b["state"] == "checked":
            single[b["question"]] = single.get(b["question"], 0) + 1
    review += [{"reason": "several-answers", "kind": "answer", "question": q} for q, n in sorted(single.items()) if n > 1]

    # Numéro étudiant : une case par colonne
    columns: dict[int, list[dict[str, Any]]] = {}
    for b in boxes:
        if b["kind"] == "id":
            columns.setdefault(b["digit"], []).append(b)
    for digit, cells in sorted(columns.items()):
        checked = [c for c in cells if c["state"] == "checked"]
        if len(checked) != 1 and not any(c["state"] == "doubtful" for c in cells):
            review.append({"reason": "id-missing" if not checked else "id-several", "kind": "id", "digit": digit})
    return review


def _where(box: dict[str, Any]) -> dict[str, Any]:
    keys = ("kind", "question", "answer", "digit", "value")
    return {k: box[k] for k in keys if k in box}


def student_number(boxes: list[dict[str, Any]]) -> str | None:
    """Numéro étudiant lu dans la grille, ou None s'il manque ou si une colonne est ambiguë."""
    digits: dict[int, list[str]] = {}
    for b in boxes:
        if b["kind"] == "id":
            digits.setdefault(b["digit"], [])
            if b["state"] == "checked":
                digits[b["digit"]].append(b["value"])
    if not digits or any(len(v) != 1 for v in digits.values()):
        return None
    return "".join(digits[d][0] for d in sorted(digits))
