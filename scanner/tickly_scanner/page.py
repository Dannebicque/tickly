"""Redressement d'une page scannée à partir des repères ArUco des coins."""

from __future__ import annotations

import cv2
import numpy as np

from .markers import find_markers

PAGE_MM = (210.0, 297.0)  # A4, comme templates/typst/epreuve.typ
# Centre de chaque repère sur la page imprimée, en mm (marge 8 mm, repère de 9 mm)
MARKER_CENTERS_MM = {0: (12.5, 12.5), 1: (197.5, 12.5), 2: (12.5, 284.5), 3: (197.5, 284.5)}
MARKER_SIZE_MM = 9.0
PX_PER_MM = 8.0  # page redressée à environ 200 ppp


def straighten(image: np.ndarray) -> tuple[np.ndarray | None, int]:
    """Page remise à plat et à l'endroit, et nombre de repères utilisés.

    Quatre repères : correction de perspective complète. Trois : correction affine (coin plié,
    agrafe). Moins : None, la page part en vérification.
    """
    markers = find_markers(image)
    ids = sorted(markers)
    size = (int(PAGE_MM[0] * PX_PER_MM), int(PAGE_MM[1] * PX_PER_MM))
    target = {i: (x * PX_PER_MM, y * PX_PER_MM) for i, (x, y) in MARKER_CENTERS_MM.items()}
    if len(ids) == 4:
        matrix, _ = cv2.findHomography(np.float32([markers[i] for i in ids]), np.float32([target[i] for i in ids]))
        return cv2.warpPerspective(image, matrix, size, flags=cv2.INTER_LINEAR, borderValue=255), 4
    if len(ids) == 3:
        matrix = cv2.getAffineTransform(np.float32([markers[i] for i in ids]), np.float32([target[i] for i in ids]))
        return cv2.warpAffine(image, matrix, size, flags=cv2.INTER_LINEAR, borderValue=255), 3
    return None, len(ids)


def ink_threshold(page: np.ndarray) -> float:
    """Seuil entre encre et papier, mesuré sur la page elle-même.

    Le papier : niveau clair dominant de la page. L'encre : le noir des repères ArUco,
    imprimés pleins. Le seuil est à mi-chemin : un papier gris ou une encre pâle le déplacent.
    """
    paper = float(np.percentile(page, 90))
    inks = []
    for x, y in MARKER_CENTERS_MM.values():
        half = MARKER_SIZE_MM / 2 * PX_PER_MM
        cx, cy = x * PX_PER_MM, y * PX_PER_MM
        region = page[int(cy - half) : int(cy + half), int(cx - half) : int(cx + half)]
        if region.size:
            inks.append(float(np.percentile(region, 20)))
    ink = min(inks) if inks else 0.0
    return ink + (paper - ink) / 2
