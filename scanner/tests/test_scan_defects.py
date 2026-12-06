"""Test de lecture sur scans simulés : QR code et repères ArUco malgré les défauts courants.

Les copies d'exemple sont rendues à 200 ppp puis dégradées (tests/scanlike.py). Chaque cas
doit relire le QR code de toutes les pages, vérifier sa clé, et trouver les quatre repères.
Ce que la simulation ne remplace pas (papier, encre, copieur réels) est listé dans
docs/architecture.md, section « Lecture des scans ».
"""

from __future__ import annotations

import numpy as np
import pytest
import scanlike
from conftest import EXAMPLE_SEED, rasterize

from tickly_scanner.markers import CORNER_IDS, find_markers
from tickly_scanner.pagecode import PageCode, parse
from tickly_scanner.qr import read_qr

EXPECTED = [PageCode(0, 1, 1), PageCode(0, 1, 2), PageCode(0, 2, 1), PageCode(0, 2, 2)]
MM = 200 / 25.4  # pixels par millimètre à 200 ppp

DEFECTS = {
    "propre": lambda img: img,
    "rotation 2°": lambda img: scanlike.rotate(img, 2),
    "rotation -4°": lambda img: scanlike.rotate(img, -4),
    "à l'envers": lambda img: scanlike.rotate(img, 180),
    "en paysage": lambda img: scanlike.rotate(img, 90),
    "décalage 5 mm": lambda img: scanlike.shift(img, int(5 * MM), int(-4 * MM)),
    "ajusté à la page 94 %": lambda img: scanlike.scale(img, 0.94),
    "perspective": lambda img: scanlike.perspective(img, 0.01),
    "bruit": lambda img: scanlike.noise(img, 14),
    "flou": lambda img: scanlike.blur(img, 3),
    "papier gris": lambda img: scanlike.gray_paper(img),
    "JPEG qualité 40": lambda img: scanlike.jpeg(img, 40),
    "poussières": lambda img: scanlike.speck(img),
    "tout à la fois": lambda img: scanlike.jpeg(scanlike.noise(scanlike.rotate(scanlike.shift(scanlike.gray_paper(img), 20, 30), -1.5), 8), 60),
}


@pytest.fixture(scope="module")
def pages(example_pdf) -> list[np.ndarray]:
    return rasterize(example_pdf, dpi=200)


@pytest.mark.parametrize("defect", DEFECTS.keys())
def test_qr_survives(pages, defect):
    damaged = [DEFECTS[defect](page) for page in pages]
    assert [parse(read_qr(image) or "", EXAMPLE_SEED) for image in damaged] == EXPECTED


@pytest.mark.parametrize("defect", DEFECTS.keys())
def test_corner_markers_survive(pages, defect):
    for page in pages:
        assert sorted(find_markers(DEFECTS[defect](page))) == list(CORNER_IDS)


def test_missing_corner_is_reported(pages):
    # Coin plié ou agrafe sur un repère : il manque, les trois autres restent trouvés
    page = pages[0].copy()
    page[: int(25 * MM), : int(25 * MM)] = 255
    assert sorted(find_markers(page)) == [1, 2, 3]


def test_blank_sheet_reads_nothing():
    # Page blanche glissée dans le paquet (verso d'une autre feuille, intercalaire)
    blank = np.full((2339, 1654), 255, dtype=np.uint8)
    assert read_qr(blank) is None
    assert find_markers(blank) == {}
