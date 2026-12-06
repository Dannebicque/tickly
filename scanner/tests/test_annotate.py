"""Copies annotées : page redressée et corrections par-dessus."""

from __future__ import annotations

import pymupdf
import pytest

from tickly_scanner.annotate import annotate
from tickly_scanner.files import UnreadableFile


def test_annotated_pdf_keeps_the_scan_and_adds_marks(example_pdf, tmp_path):
    output = tmp_path / "annotee" / "copie-1.pdf"
    marks = [{"shape": s, "x": 30, "y": 100 + 10 * i, "size": 4} for i, s in enumerate(["tick", "cross", "ring"])]
    texts = [{"x": 60, "y": 8, "text": "Note : 14,5 / 20 · Élève", "size": 12}]

    assert annotate([{"file": str(example_pdf), "page": 1, "marks": marks, "texts": texts}, {"file": str(example_pdf), "page": 2}], output) == 2

    with pymupdf.open(output) as document:
        assert document.page_count == 2
        first = document[0]
        assert "Note : 14,5 / 20 · Élève" in first.get_text()
        assert len(first.get_images()) == 1
        assert len(first.get_drawings()) == 4  # coche, croix (deux traits), cercle


def test_missing_page(example_pdf, tmp_path):
    with pytest.raises(UnreadableFile, match="Page 9 absente"):
        annotate([{"file": str(example_pdf), "page": 9}], tmp_path / "x.pdf")


def test_command_line(example_pdf, tmp_path):
    import json
    import subprocess
    import sys

    request = tmp_path / "demande.json"
    request.write_text(json.dumps({"pages": [{"file": str(example_pdf), "page": 2}], "output": str(tmp_path / "c.pdf")}))
    result = subprocess.run([sys.executable, "-m", "tickly_scanner.annotate", str(request)], capture_output=True, text=True, check=True)
    assert json.loads(result.stdout) == {"pages": 1}
