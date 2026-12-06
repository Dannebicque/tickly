"""Lecture complète d'une page : redressement, QR code, cases cochées, cas douteux.

Une copie d'exemple est « remplie » par un élève simulé (tests/scanlike.py), dégradée
comme par un copieur, puis lue. Les cases ambiguës doivent partir en vérification
plutôt qu'être devinées.
"""

from __future__ import annotations

import json

import cv2
import numpy as np
import pytest
import scanlike
from conftest import EXAMPLE_SEED, rasterize

from tickly_scanner.__main__ import main
from tickly_scanner.layout import Layout
from tickly_scanner.read import read_page, student_number

DPI = 200
STUDENT = "20260042"


@pytest.fixture(scope="module")
def layout(example_layout_file) -> Layout:
    return Layout.load(example_layout_file)


def _box(layout: Layout, page: int, **match):
    for box in layout.boxes(1, page):
        if all(getattr(box, k) == v for k, v in match.items()):
            return box
    raise LookupError(match)


@pytest.fixture(scope="module")
def filled_pages(example_pdf, layout) -> list[np.ndarray]:
    """Copie 1 remplie : numéro étudiant, réponses nettes, hachurées, une coche, une erreur."""
    first, second = rasterize(example_pdf, dpi=DPI)[:2]
    for column, digit in enumerate(STUDENT):
        scanlike.fill(first, _box(layout, 1, kind="id", digit=column, value=digit), DPI)
    scanlike.fill(first, _box(layout, 1, kind="answer", question=1, answer=0), DPI)
    scanlike.scribble(first, _box(layout, 1, kind="answer", question=2, answer=1), DPI)
    scanlike.tick(first, _box(layout, 1, kind="answer", question=3, answer=2), DPI)
    # Question 4 (une seule réponse) : deux cases noircies ; question 5 (plusieurs) : deux aussi
    scanlike.fill(second, _box(layout, 2, kind="answer", question=4, answer=0), DPI)
    scanlike.fill(second, _box(layout, 2, kind="answer", question=4, answer=3), DPI)
    scanlike.fill(second, _box(layout, 2, kind="answer", question=5, answer=1), DPI)
    scanlike.fill(second, _box(layout, 2, kind="answer", question=5, answer=2), DPI)
    scanlike.fill(second, _box(layout, 2, kind="grade", question=6, value="2"), DPI)
    return [first, second]


DEFECTS = {
    "propre": lambda img: img,
    "rotation -3°": lambda img: scanlike.rotate(img, -3),
    "à l'envers": lambda img: scanlike.rotate(img, 180),
    "ajusté à la page 94 %": lambda img: scanlike.scale(img, 0.94),
    "papier gris": lambda img: scanlike.gray_paper(img),
    "tout à la fois": lambda img: scanlike.jpeg(scanlike.noise(scanlike.rotate(scanlike.shift(scanlike.gray_paper(img), 20, 30), -1.5), 8), 60),
}


def _states(result, kind: str, question: int | None = None) -> dict:
    return {
        (b.get("answer"), b.get("value")): b["state"]
        for b in result["boxes"]
        if b["kind"] == kind and (question is None or b.get("question") == question)
    }


@pytest.mark.parametrize("defect", DEFECTS.keys())
def test_first_page(filled_pages, layout, defect):
    result = read_page(DEFECTS[defect](filled_pages[0]), layout, EXAMPLE_SEED, exam=0)

    assert (result["status"], result["copy"], result["page"], result["markers"]) == ("ok", 1, 1, 4)
    assert student_number(result["boxes"]) == STUDENT
    assert _states(result, "answer", 1) == {(0, None): "checked", (1, None): "empty", (2, None): "empty", (3, None): "empty"}
    assert _states(result, "answer", 2)[(1, None)] == "checked"
    assert _states(result, "answer", 3)[(2, None)] == "doubtful"
    assert {"reason": "doubtful", "kind": "answer", "question": 3, "answer": 2} in result["review"]
    assert result["confidence"] == 0.0


@pytest.mark.parametrize("defect", DEFECTS.keys())
def test_second_page(filled_pages, layout, defect):
    result = read_page(DEFECTS[defect](filled_pages[1]), layout, EXAMPLE_SEED, exam=0)

    assert (result["status"], result["copy"], result["page"]) == ("ok", 1, 2)
    checked = {(b["question"], b.get("answer"), b.get("value")) for b in result["boxes"] if b["state"] == "checked"}
    assert checked == {(4, 0, None), (4, 3, None), (5, 1, None), (5, 2, None), (6, None, "2")}
    assert result["review"] == [{"reason": "several-answers", "kind": "answer", "question": 4}]
    assert result["confidence"] > 0.5


def test_three_markers_are_enough(filled_pages, layout):
    page = filled_pages[1].copy()
    page[-int(30 * DPI / 25.4) :, -int(30 * DPI / 25.4) :] = 255  # coin bas droit arraché
    result = read_page(page, layout, EXAMPLE_SEED, exam=0)
    assert (result["status"], result["markers"]) == ("ok", 3)
    assert len([b for b in result["boxes"] if b["state"] == "checked"]) == 5


def test_other_exam_is_refused(filled_pages, layout):
    assert read_page(filled_pages[0], layout, EXAMPLE_SEED, exam=7)["status"] == "foreign"
    assert read_page(filled_pages[0], layout, seed=1, exam=0)["status"] == "foreign"


def test_blank_and_unidentified_pages(layout):
    blank = np.full((2339, 1654), 255, dtype=np.uint8)
    assert read_page(blank, layout, EXAMPLE_SEED, exam=0)["status"] == "blank"


def test_command_line(example_pdf, example_layout_file, capsys):
    assert main(["--layout", str(example_layout_file), "--seed", str(EXAMPLE_SEED), "--exam", "0", str(example_pdf)]) == 0
    pages = json.loads(capsys.readouterr().out)["pages"]

    assert [(p["filePage"], p["status"], p["copy"], p["page"]) for p in pages] == [(1, "ok", 1, 1), (2, "ok", 1, 2), (3, "ok", 2, 1), (4, "ok", 2, 2)]
    # Copie vierge : rien de coché, numéro étudiant absent signalé
    assert all(b["state"] == "empty" for p in pages for b in p["boxes"])
    assert pages[0]["studentNumber"] is None
    assert {"reason": "id-missing", "kind": "id", "digit": 0} in pages[0]["review"]


def _without_qr(image: np.ndarray) -> np.ndarray:
    """La page avec son QR code effacé (tache, déchirure)."""
    found, points = cv2.QRCodeDetector().detect(image)
    assert found
    x0, y0 = points[0].min(axis=0).astype(int) - 10
    x1, y1 = points[0].max(axis=0).astype(int) + 10
    page = image.copy()
    page[y0:y1, x0:x1] = 255
    return page


def test_page_attached_by_hand(filled_pages, layout):
    page = _without_qr(filled_pages[0])
    assert read_page(page, layout, EXAMPLE_SEED, exam=0)["status"] == "unidentified"

    result = read_page(page, layout, EXAMPLE_SEED, exam=0, forced=(1, 1))
    assert (result["status"], result["copy"], result["page"], result["forced"]) == ("ok", 1, 1, True)
    assert student_number(result["boxes"]) == STUDENT

    # Page qui n'existe pas dans cette épreuve
    assert read_page(page, layout, EXAMPLE_SEED, exam=0, forced=(1, 9))["status"] == "foreign"
    assert read_page(page, layout, EXAMPLE_SEED, exam=0, forced=(99, 1))["status"] == "foreign"
