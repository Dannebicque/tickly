"""Dépôt groupé : QR code de chaque page, puis regroupement des pages en un PDF par épreuve.

Le dépôt depuis l'accueil mélange des copies de plusieurs épreuves. ``sort_file`` relit seulement le
QR code de chaque page (sans position des cases : l'épreuve n'est pas encore connue) et enregistre
une vignette ; l'application vérifie la clé avec la graine de l'épreuve, puis ``split_pages``
rassemble les pages d'une même épreuve dans un PDF, lu ensuite comme un dépôt ordinaire.

Ligne de commande (sans Docker, App\\Scan\\PythonScanReader) :

    python -m tickly_scanner.sort sort [--thumbs dossier/] depot.pdf
    python -m tickly_scanner.sort split --output epreuve.pdf depot.pdf:1 depot.pdf:3 photo.jpg:1
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path
from typing import Any

import cv2
import pymupdf

from .files import UnreadableFile, pages_of
from .page import straighten
from .qr import read_qr

# Assez large pour lire le numéro de copie imprimé et le nom écrit par l'élève
THUMB_WIDTH = 800


def sort_file(path: Path, thumbs: Path | None = None) -> list[dict[str, Any]]:
    """Une entrée par page : ``filePage``, ``qr`` (texte lu ou None), ``markers`` (repères d'angle vus)
    et ``thumb`` (nom de la vignette, sauf pour les pages blanches : ni QR ni repère)."""
    pages = []
    for number, image in pages_of(path):
        page, markers = straighten(image)
        text = (read_qr(page) if page is not None else None) or read_qr(image)
        entry: dict[str, Any] = {"filePage": number, "qr": text, "markers": markers, "thumb": None}
        if thumbs is not None and (text is not None or markers > 0):
            thumbs.mkdir(parents=True, exist_ok=True)
            source = page if page is not None else image
            height = round(source.shape[0] * THUMB_WIDTH / source.shape[1])
            small = cv2.resize(source, (THUMB_WIDTH, height), interpolation=cv2.INTER_AREA)
            name = f"{number}.png"
            cv2.imwrite(str(thumbs / name), small, [cv2.IMWRITE_PNG_COMPRESSION, 9])
            entry["thumb"] = name
        pages.append(entry)
    return pages


def split_pages(pages: list[tuple[Path, int]], output: Path) -> int:
    """Écrit dans ``output`` (PDF) les pages demandées, dans l'ordre : (fichier, numéro de page à partir de 1)."""
    document = pymupdf.open()
    for path, number in pages:
        if path.suffix.lower() == ".pdf":
            try:
                with pymupdf.open(path) as source:
                    if not 1 <= number <= source.page_count:
                        raise UnreadableFile(f"Page {number} absente de {path.name}")
                    document.insert_pdf(source, from_page=number - 1, to_page=number - 1)
            except UnreadableFile:
                raise
            except Exception as error:  # PDF abîmé
                raise UnreadableFile(f"PDF illisible : {path.name}") from error
        else:
            if number != 1:
                raise UnreadableFile(f"Page {number} absente de {path.name}")
            image = cv2.imread(str(path), cv2.IMREAD_GRAYSCALE)
            if image is None:
                raise UnreadableFile(f"Image illisible : {path.name}")
            _, png = cv2.imencode(".png", image)
            # Page A4 : l'image garde ses proportions, centrée
            page = document.new_page(width=595, height=842)
            page.insert_image(page.rect, stream=png.tobytes(), keep_proportion=True)
    output.parent.mkdir(parents=True, exist_ok=True)
    count = document.page_count
    document.save(output)
    document.close()
    return count


def _source(value: str) -> tuple[Path, int]:
    path, _, page = value.rpartition(":")
    if not path or not page.isdigit():
        raise argparse.ArgumentTypeError(f"fichier:page attendu, reçu {value}")
    return Path(path), int(page)


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="tickly_scanner.sort", description="Trie un dépôt de scans par épreuve.")
    commands = parser.add_subparsers(dest="command", required=True)
    sort = commands.add_parser("sort", help="QR code et vignette de chaque page")
    sort.add_argument("--thumbs", type=Path)
    sort.add_argument("file", type=Path)
    split = commands.add_parser("split", help="PDF des pages demandées")
    split.add_argument("--output", type=Path, required=True)
    split.add_argument("pages", type=_source, nargs="+")
    args = parser.parse_args(argv)

    try:
        if args.command == "sort":
            result: dict[str, Any] = {"pages": sort_file(args.file, args.thumbs)}
        else:
            result = {"pages": split_pages(args.pages, args.output)}
    except UnreadableFile as error:
        print(error, file=sys.stderr)
        return 2
    json.dump(result, sys.stdout, ensure_ascii=False)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
