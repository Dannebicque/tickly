"""Mesure du remplissage des cases et décision : cochée, vide ou douteuse."""

from __future__ import annotations

from dataclasses import dataclass

import numpy as np

from .layout import Box
from .page import PX_PER_MM

# Part de la case noircie (bordure exclue). Entre les deux seuils, la case est douteuse
# et part à l'écran de vérification. À ajuster sur de vrais scans.
CHECKED_FROM = 0.35
EMPTY_UNTIL = 0.12
# Marge intérieure ignorée : le trait de la case (0,9 pt) et l'erreur de recalage
INSET_MM = 0.6


@dataclass(frozen=True)
class Reading:
    box: Box
    fill: float
    state: str  # checked, empty, doubtful
    confidence: float  # 0 : à vérifier, 1 : aucun doute


def fill_ratio(page: np.ndarray, box: Box, threshold: float) -> float:
    left = int(round((box.x + INSET_MM) * PX_PER_MM))
    top = int(round((box.y + INSET_MM) * PX_PER_MM))
    side = int(round((box.size - 2 * INSET_MM) * PX_PER_MM))
    region = page[top : top + side, left : left + side]
    if region.size == 0:
        return 0.0
    return float(np.count_nonzero(region < threshold)) / region.size


def classify(fill: float) -> tuple[str, float]:
    if fill >= CHECKED_FROM:
        return "checked", min(1.0, 0.5 + (fill - CHECKED_FROM) / 0.4)
    if fill <= EMPTY_UNTIL:
        return "empty", min(1.0, 0.5 + (EMPTY_UNTIL - fill) / 0.16)
    return "doubtful", 0.0


def read_box(page: np.ndarray, box: Box, threshold: float) -> Reading:
    fill = fill_ratio(page, box, threshold)
    state, confidence = classify(fill)
    return Reading(box, round(fill, 3), state, round(confidence, 2))
