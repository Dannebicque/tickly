"""Repères ArUco des coins de page (dictionnaire 4×4, identifiants 0 à 3).

Sur la copie imprimée : 0 en haut à gauche, 1 en haut à droite, 2 en bas à gauche,
3 en bas à droite (templates/typst/epreuve.typ). Ils servent à redresser la page scannée.
"""

from __future__ import annotations

import cv2
import numpy as np

CORNER_IDS = (0, 1, 2, 3)


def find_markers(image: np.ndarray) -> dict[int, np.ndarray]:
    """Centre (x, y) de chaque repère trouvé, par identifiant. Les autres sont absents du résultat."""
    dictionary = cv2.aruco.getPredefinedDictionary(cv2.aruco.DICT_4X4_50)
    parameters = cv2.aruco.DetectorParameters()
    # Scans flous ou bruités : coins affinés au sous-pixel
    parameters.cornerRefinementMethod = cv2.aruco.CORNER_REFINE_SUBPIX
    detector = cv2.aruco.ArucoDetector(dictionary, parameters)
    corners, ids, _ = detector.detectMarkers(image)
    found: dict[int, np.ndarray] = {}
    if ids is None:
        return found
    for marker_corners, marker_id in zip(corners, ids.flatten()):
        if int(marker_id) in CORNER_IDS:
            found[int(marker_id)] = marker_corners.reshape(4, 2).mean(axis=0)
    return found
