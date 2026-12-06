"""Ligne de commande, utilisée sans Docker (App\\Scan\\PythonScanReader) :

    python -m tickly_scanner --layout mise-en-page.json --seed 1234 --exam 42 [--images dossier/] [--copy 3 --page 1] scan.pdf [photo.jpg …]

Écrit sur la sortie standard un JSON : une entrée par page scannée, dans l'ordre des fichiers.
Avec Docker, le même travail passe par le service HTTP (tickly_scanner.server).
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

from .files import UnreadableFile, read_files
from .layout import Layout


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="tickly_scanner", description="Lit des copies Tickly scannées.")
    parser.add_argument("--layout", type=Path, required=True)
    parser.add_argument("--seed", type=int, required=True)
    parser.add_argument("--exam", type=int, required=True)
    parser.add_argument("--images", type=Path, help="dossier des pages à vérifier, redressées (PNG)")
    parser.add_argument("--copy", type=int, help="avec --page : pages rattachées à la main à cette copie")
    parser.add_argument("--page", type=int)
    parser.add_argument("files", type=Path, nargs="+")
    args = parser.parse_args(argv)
    if (args.copy is None) != (args.page is None):
        parser.error("--copy et --page vont ensemble")
    forced = (args.copy, args.page) if args.copy is not None else None

    try:
        pages = read_files(Layout.load(args.layout), args.seed, args.exam, args.files, args.images, forced)
    except UnreadableFile as error:
        print(error, file=sys.stderr)
        return 2
    json.dump({"pages": pages}, sys.stdout, ensure_ascii=False)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
