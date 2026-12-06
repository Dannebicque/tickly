"""Lecture du QR code d'une page scannée."""

from __future__ import annotations

from collections.abc import Iterator

import cv2
import numpy as np


def _variants(image: np.ndarray) -> Iterator[np.ndarray]:
    yield image
    # Scan pâle ou grisé : binarisation
    _, binary = cv2.threshold(image, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    yield binary
    # Basse résolution : modules agrandis
    yield cv2.resize(image, None, fx=2, fy=2, interpolation=cv2.INTER_CUBIC)


def read_qr(image: np.ndarray) -> str | None:
    """Texte du QR code de la page, ou None s'il est introuvable ou illisible.

    L'image est en niveaux de gris et le QR est cherché sur la page entière.
    Deux détecteurs d'OpenCV sont essayés, sur l'image brute puis retouchée :
    le détecteur « Aruco », plus tolérant aux petits modules, puis le classique.
    """
    detectors = (cv2.QRCodeDetectorAruco(), cv2.QRCodeDetector())
    for variant in _variants(image):
        for detector in detectors:
            text, _, _ = detector.detectAndDecode(variant)
            if text:
                return text
    return None
