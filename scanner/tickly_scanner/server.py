"""Service HTTP de lecture, pour le conteneur « scanner » de compose.yaml.

    python -m tickly_scanner.server   # écoute sur le port 8000

POST /read avec un JSON ``{"layout": …, "seed": …, "exam": …, "files": […], "images": …}`` :
chemins partagés avec l'application (volume var/), jamais en dehors de TICKLY_ROOT. ``images``
(facultatif) : dossier où enregistrer les pages à vérifier, redressées. ``forced`` (facultatif,
``{"copy": n, "page": n}``) : pages rattachées à la main, lues sans leur QR code.
Réponse : ``{"pages": […]}`` comme la ligne de commande, ou ``{"error": …}``.

Dépôt groupé (tickly_scanner.sort) :
POST /sort ``{"file": …, "thumbs": …}`` : QR code et vignette de chaque page, ``{"pages": […]}`` ;
POST /split ``{"pages": [{"file": …, "page": n}, …], "output": …}`` : PDF de ces pages, ``{"pages": n}``.

Copies annotées (tickly_scanner.annotate) :
POST /annotate ``{"pages": [{"file": …, "page": n, "marks": […], "texts": […]}, …], "output": …}`` : ``{"pages": n}``.
GET /health répond « ok » (contrôle de santé du conteneur).

Service interne : il n'est pas publié hors du réseau de Docker Compose.
"""

from __future__ import annotations

import json
import os
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from typing import Any

from .files import UnreadableFile, read_files
from .layout import Layout
from .annotate import annotate
from .sort import sort_file, split_pages

MAX_REQUEST = 64 * 1024


class BadRequest(ValueError):
    pass


def resolve(root: Path, value: Any) -> Path:
    """Chemin d'un fichier existant sous ``root`` (pas de ../ ni de lien qui en sorte)."""
    if not isinstance(value, str) or value == "":
        raise BadRequest("Chemin de fichier attendu.")
    path = Path(value).resolve()
    if not path.is_relative_to(root.resolve()) or not path.is_file():
        raise BadRequest(f"Fichier introuvable : {Path(value).name}")
    return path


def directory(root: Path, value: Any) -> Path:
    """Dossier sous ``root`` (créé au besoin), sans en sortir."""
    if not isinstance(value, str) or value == "":
        raise BadRequest("Dossier attendu.")
    path = Path(value).resolve()
    if not path.is_relative_to(root.resolve()) or path == root.resolve():
        raise BadRequest("Dossier refusé.")
    return path


def output_file(root: Path, value: Any) -> Path:
    """Fichier PDF à écrire sous ``root`` (dossiers créés au besoin), sans en sortir ni écraser."""
    if not isinstance(value, str) or not value.endswith(".pdf"):
        raise BadRequest("Fichier PDF de sortie attendu.")
    path = Path(value).resolve()
    if not path.is_relative_to(root.resolve()) or path.exists():
        raise BadRequest("Fichier de sortie refusé.")
    return path


def handle_sort(root: Path, request: dict[str, Any]) -> dict[str, Any]:
    thumbs = directory(root, request["thumbs"]) if request.get("thumbs") is not None else None
    return {"pages": sort_file(resolve(root, request.get("file")), thumbs)}


def handle_split(root: Path, request: dict[str, Any]) -> dict[str, Any]:
    pages = request.get("pages")
    if not isinstance(pages, list) or not pages:
        raise BadRequest("Champs attendus : pages, output.")
    sources = []
    for item in pages:
        if not isinstance(item, dict) or not isinstance(item.get("page"), int):
            raise BadRequest("Chaque page : file et page.")
        sources.append((resolve(root, item.get("file")), item["page"]))
    return {"pages": split_pages(sources, output_file(root, request.get("output")))}


def handle_annotate(root: Path, request: dict[str, Any]) -> dict[str, Any]:
    pages = request.get("pages")
    if not isinstance(pages, list) or not pages:
        raise BadRequest("Champs attendus : pages, output.")
    entries = []
    for item in pages:
        if not isinstance(item, dict) or not isinstance(item.get("page"), int):
            raise BadRequest("Chaque page : file, page, marks, texts.")
        marks, texts = item.get("marks", []), item.get("texts", [])
        if not isinstance(marks, list) or not isinstance(texts, list):
            raise BadRequest("marks et texts : des listes.")
        entries.append({"file": str(resolve(root, item.get("file"))), "page": item["page"], "marks": marks, "texts": texts})
    output = output_file(root, request.get("output"))
    try:
        return {"pages": annotate(entries, output)}
    except (KeyError, TypeError, ValueError) as error:
        raise BadRequest(f"Annotation mal formée : {error}") from error


ROUTES = {"/read": "handle", "/sort": "handle_sort", "/split": "handle_split", "/annotate": "handle_annotate"}


def handle(root: Path, request: dict[str, Any]) -> dict[str, Any]:
    seed, exam, files = request.get("seed"), request.get("exam"), request.get("files")
    if not isinstance(seed, int) or not isinstance(exam, int) or not isinstance(files, list) or not files:
        raise BadRequest("Champs attendus : layout, seed, exam, files.")
    layout = Layout.load(resolve(root, request.get("layout")))
    images = directory(root, request["images"]) if request.get("images") is not None else None
    forced = request.get("forced")
    if forced is not None:
        if not isinstance(forced, dict) or not all(isinstance(forced.get(k), int) and forced[k] > 0 for k in ("copy", "page")):
            raise BadRequest("forced : copy et page attendus.")
        forced = (forced["copy"], forced["page"])
    return {"pages": read_files(layout, seed, exam, [resolve(root, f) for f in files], images, forced)}


class Handler(BaseHTTPRequestHandler):
    root = Path(os.environ.get("TICKLY_ROOT", "/app/var"))

    def do_GET(self) -> None:  # noqa: N802 (nom imposé par http.server)
        if self.path == "/health":
            self._send(HTTPStatus.OK, {"status": "ok"})
        else:
            self._send(HTTPStatus.NOT_FOUND, {"error": "Adresse inconnue."})

    def do_POST(self) -> None:  # noqa: N802
        if self.path not in ROUTES:
            self._send(HTTPStatus.NOT_FOUND, {"error": "Adresse inconnue."})
            return
        length = int(self.headers.get("Content-Length") or 0)
        if length <= 0 or length > MAX_REQUEST:
            self._send(HTTPStatus.BAD_REQUEST, {"error": "Requête vide ou trop longue."})
            return
        try:
            request = json.loads(self.rfile.read(length))
            if not isinstance(request, dict):
                raise BadRequest("Objet JSON attendu.")
            self._send(HTTPStatus.OK, globals()[ROUTES[self.path]](self.root, request))
        except (BadRequest, json.JSONDecodeError) as error:
            self._send(HTTPStatus.BAD_REQUEST, {"error": str(error)})
        except UnreadableFile as error:
            self._send(HTTPStatus.UNPROCESSABLE_ENTITY, {"error": str(error)})

    def _send(self, status: HTTPStatus, body: dict[str, Any]) -> None:
        data = json.dumps(body, ensure_ascii=False).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)


def main() -> None:
    port = int(os.environ.get("PORT", "8000"))
    # Une lecture à la fois : le worker Symfony envoie les fichiers l'un après l'autre
    HTTPServer(("0.0.0.0", port), Handler).serve_forever()


if __name__ == "__main__":
    main()
