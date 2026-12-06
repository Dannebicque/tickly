"""Outils communs aux tests : compiler les copies d'exemple avec Typst et les « imprimer »."""

from __future__ import annotations

import json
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


def _typst_module():
    try:
        import typst  # module Python, faute de binaire

        return typst
    except ImportError:
        pytest.skip("Typst est introuvable (TYPST_BIN, typst ou module Python typst).")


def _binary() -> str | None:
    return os.environ.get("TYPST_BIN") or shutil.which("typst")


def _compile(output: Path) -> None:
    if binary := _binary():
        subprocess.run([binary, "compile", "--root", str(TYPST_DIR), str(TYPST_DIR / "epreuve.typ"), str(output)], check=True)
        return
    _typst_module().compile(str(TYPST_DIR / "epreuve.typ"), output=str(output), root=str(TYPST_DIR))


def _query(selector: str) -> list:
    """Comme App\\Print\\CopyGenerator : métadonnées relevées par `typst query`."""
    if binary := _binary():
        command = [binary, "query", "--root", str(TYPST_DIR), "--field", "value", str(TYPST_DIR / "epreuve.typ"), selector]
        return json.loads(subprocess.run(command, check=True, capture_output=True, text=True).stdout)
    return json.loads(_typst_module().query(str(TYPST_DIR / "epreuve.typ"), selector, field="value", root=str(TYPST_DIR)))


@pytest.fixture(scope="session")
def example_layout_file(tmp_path_factory: pytest.TempPathFactory) -> Path:
    path = tmp_path_factory.mktemp("layout") / "layout.json"
    path.write_text(json.dumps({"boxes": _query("<tk-box>"), "copies": _query("<tk-copy>")}), encoding="utf-8")
    return path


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
