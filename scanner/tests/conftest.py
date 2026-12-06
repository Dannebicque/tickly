"""Outils communs aux tests : compiler les copies d'exemple avec Typst et les « imprimer »."""

from __future__ import annotations

import os
import shutil
import subprocess
from pathlib import Path

import numpy as np
import pymupdf
import pytest

ROOT = Path(__file__).resolve().parents[2]
TYPST_DIR = ROOT / "templates" / "typst"
# Graine de templates/typst/exemple.json (App\Command\ExampleDataCommand::SEED)
EXAMPLE_SEED = 42


def _compile(output: Path) -> None:
    binary = os.environ.get("TYPST_BIN") or shutil.which("typst")
    if binary:
        subprocess.run([binary, "compile", "--root", str(TYPST_DIR), str(TYPST_DIR / "epreuve.typ"), str(output)], check=True)
        return
    try:
        import typst  # module Python, faute de binaire
    except ImportError:
        pytest.skip("Typst est introuvable (TYPST_BIN, typst ou module Python typst).")
    typst.compile(str(TYPST_DIR / "epreuve.typ"), output=str(output), root=str(TYPST_DIR))


@pytest.fixture(scope="session")
def example_pdf(tmp_path_factory: pytest.TempPathFactory) -> Path:
    output = tmp_path_factory.mktemp("copies") / "copies.pdf"
    _compile(output)
    return output


def rasterize(pdf: Path, dpi: int = 200) -> list[np.ndarray]:
    """Les pages en niveaux de gris, comme un scanner réglé à `dpi`."""
    pages = []
    with pymupdf.open(pdf) as document:
        for page in document:
            pixmap = page.get_pixmap(dpi=dpi, colorspace=pymupdf.csGRAY)
            pages.append(np.frombuffer(pixmap.samples, dtype=np.uint8).reshape(pixmap.height, pixmap.width).copy())
    return pages
