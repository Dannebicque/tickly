"""Questions à beaucoup de réponses (jusqu'à 26, de A à Z) : la copie reste lisible.

Les cases d'une question ne doivent ni sortir de la page ni se chevaucher, sur la copie
comme sur la feuille réponse séparée, et la lecture retrouve les cases cochées.
"""

from __future__ import annotations

import json
import string
import subprocess
from pathlib import Path

import pytest
import scanlike
from conftest import EXAMPLE_SEED, TYPST_DIR, _binary, rasterize

from tickly_scanner.layout import Layout
from tickly_scanner.read import read_page

DPI = 200
PAGE_WIDTH = 210


def _data(answers: int, separate: bool) -> dict:
    data = json.loads((TYPST_DIR / "exemple.json").read_text(encoding="utf-8"))
    data["exam"]["separate"] = separate
    data["copies"] = data["copies"][:1]
    question = next(i for i in data["copies"][0]["items"] if i["k"] == "q" and i["ty"] == "u")
    question["ty"] = "m"
    question["a"] = [[{"t": f"Réponse {n + 1}"}] for n in range(answers)]
    question["letters"] = list(string.ascii_uppercase[:answers])
    question["cols"] = 4
    return data


def _compile(tmp_path: Path, data: dict) -> tuple[Path, Layout]:
    binary = _binary()
    if binary is None:
        pytest.skip("Binaire Typst introuvable (TYPST_BIN ou typst).")
    # Typst lit les données depuis le dossier du gabarit : fichier temporaire à côté de lui
    source = TYPST_DIR / f"test-{tmp_path.name}.json"
    source.write_text(json.dumps(data), encoding="utf-8")
    template = str(TYPST_DIR / "epreuve.typ")
    options = ["--root", str(TYPST_DIR), "--input", f"data={source.name}"]
    try:
        pdf = tmp_path / "copie.pdf"
        subprocess.run([binary, "compile", *options, template, str(pdf)], check=True)

        def query(selector: str) -> list:
            command = [binary, "query", *options, "--field", "value", template, selector]
            return json.loads(subprocess.run(command, check=True, capture_output=True, text=True).stdout)

        layout = Layout.from_query(query("<tk-box>"), query("<tk-copy>"))
    finally:
        source.unlink()
    return pdf, layout


@pytest.mark.parametrize("separate", [False, True], ids=["sur la copie", "feuille séparée"])
@pytest.mark.parametrize("answers", [13, 26])
def test_many_answers_fit_and_are_read(tmp_path, answers, separate):
    pdf, layout = _compile(tmp_path, _data(answers, separate))

    boxes = [(page, b) for (copy, page), bs in layout.pages.items() for b in bs if b.kind == "answer" and b.question == 1]
    assert sorted(b.answer for _, b in boxes) == list(range(answers))
    for _, box in boxes:
        assert 0 < box.x and box.x + box.size < PAGE_WIDTH - 5, f"Case {box.answer} hors de la page"
    for i, (page_a, a) in enumerate(boxes):
        for page_b, b in boxes[i + 1 :]:
            overlap = page_a == page_b and abs(a.x - b.x) < a.size and abs(a.y - b.y) < a.size
            assert not overlap, f"Cases {a.answer} et {b.answer} superposées"

    page = boxes[0][0]
    image = rasterize(pdf, dpi=DPI)[page - 1]
    for _, box in boxes:
        if box.answer in (0, answers - 1):
            scanlike.fill(image, box, DPI)
    result = read_page(image, layout, EXAMPLE_SEED, exam=0)
    checked = {b["answer"] for b in result["boxes"] if b["kind"] == "answer" and b.get("question") == 1 and b["state"] == "checked"}
    assert checked == {0, answers - 1}
