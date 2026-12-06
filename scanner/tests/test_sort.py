"""Dépôt groupé : QR code de chaque page, puis un PDF par épreuve (tickly_scanner.sort)."""

from __future__ import annotations

import json
import shutil
import subprocess
import sys

import cv2
import numpy as np
import pymupdf
import pytest
from conftest import EXAMPLE_SEED, rasterize

from tickly_scanner.files import UnreadableFile
from tickly_scanner.pagecode import parse
from tickly_scanner.sort import sort_file, split_pages


def test_sort_reads_each_qr_and_saves_thumbnails(example_pdf, tmp_path):
    pages = sort_file(example_pdf, tmp_path / "vignettes")

    assert [p["filePage"] for p in pages] == [1, 2, 3, 4]
    codes = [parse(p["qr"], EXAMPLE_SEED) for p in pages]
    assert [(c.copy, c.page) for c in codes] == [(1, 1), (1, 2), (2, 1), (2, 2)]
    thumb = cv2.imread(str(tmp_path / "vignettes" / pages[0]["thumb"]))
    assert thumb.shape[1] == 800
    assert {p["markers"] for p in pages} == {4}


def test_sort_without_thumbnails_and_blank_page(tmp_path):
    blank = tmp_path / "blanche.png"
    cv2.imwrite(str(blank), 255 * np.ones((1100, 800), dtype="uint8"))

    assert sort_file(blank, tmp_path / "vignettes") == [{"filePage": 1, "qr": None, "markers": 0, "thumb": None}]


def test_split_gathers_pages_from_pdf_and_images(example_pdf, tmp_path):
    photo = tmp_path / "photo.png"
    cv2.imwrite(str(photo), rasterize(example_pdf)[3])
    output = tmp_path / "epreuve" / "tri.pdf"

    assert split_pages([(example_pdf, 3), (photo, 1), (example_pdf, 1)], output) == 3

    with pymupdf.open(output) as document:
        assert document.page_count == 3
    qr = [p["qr"] for p in sort_file(output)]
    assert [(c.copy, c.page) for c in (parse(t, EXAMPLE_SEED) for t in qr)] == [(2, 1), (2, 2), (1, 1)]


def test_split_refuses_missing_pages(example_pdf, tmp_path):
    with pytest.raises(UnreadableFile, match="Page 9 absente"):
        split_pages([(example_pdf, 9)], tmp_path / "x.pdf")


def test_command_line(example_pdf, tmp_path):
    shutil.copy(example_pdf, tmp_path / "depot.pdf")
    run = [sys.executable, "-m", "tickly_scanner.sort"]

    sorted_ = subprocess.run([*run, "sort", str(tmp_path / "depot.pdf")], capture_output=True, text=True, check=True)
    assert len(json.loads(sorted_.stdout)["pages"]) == 4

    split = subprocess.run([*run, "split", "--output", str(tmp_path / "a.pdf"), f"{tmp_path / 'depot.pdf'}:2"], capture_output=True, text=True, check=True)
    assert json.loads(split.stdout) == {"pages": 1}

    missing = subprocess.run([*run, "split", "--output", str(tmp_path / "b.pdf"), f"{tmp_path / 'depot.pdf'}:7"], capture_output=True, text=True)
    assert missing.returncode == 2
