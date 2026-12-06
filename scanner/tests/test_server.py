"""Service HTTP du conteneur « scanner » : même lecture que la ligne de commande, chemins confinés."""

from __future__ import annotations

import json
import shutil
import threading
import urllib.error
import urllib.request
from http.server import HTTPServer

import cv2
import pytest
from conftest import EXAMPLE_SEED

from tickly_scanner.server import Handler


@pytest.fixture()
def server(tmp_path):
    root = tmp_path / "var"
    root.mkdir()
    handler = type("TestHandler", (Handler,), {"root": root})
    httpd = HTTPServer(("127.0.0.1", 0), handler)
    thread = threading.Thread(target=httpd.serve_forever, daemon=True)
    thread.start()
    yield root, f"http://127.0.0.1:{httpd.server_port}"
    httpd.shutdown()


def _post(url: str, body: object, path: str = "/read") -> tuple[int, dict]:
    request = urllib.request.Request(url + path, data=json.dumps(body).encode(), headers={"Content-Type": "application/json"})
    try:
        with urllib.request.urlopen(request) as response:
            return response.status, json.loads(response.read())
    except urllib.error.HTTPError as error:
        return error.code, json.loads(error.read())


def test_health(server):
    _, url = server
    with urllib.request.urlopen(url + "/health") as response:
        assert json.loads(response.read()) == {"status": "ok"}


def test_reads_files_under_root(server, example_pdf, example_layout_file):
    root, url = server
    shutil.copy(example_pdf, root / "scan.pdf")
    shutil.copy(example_layout_file, root / "layout.json")

    status, body = _post(url, {"layout": str(root / "layout.json"), "seed": EXAMPLE_SEED, "exam": 0, "files": [str(root / "scan.pdf")]})

    assert status == 200
    assert [(p["status"], p["copy"], p["page"]) for p in body["pages"]] == [("ok", 1, 1), ("ok", 1, 2), ("ok", 2, 1), ("ok", 2, 2)]


def test_refuses_paths_outside_root(server, example_pdf, example_layout_file):
    root, url = server
    shutil.copy(example_layout_file, root / "layout.json")

    for path in (str(example_pdf), str(root / ".." / example_pdf.name), str(root / "absent.pdf")):
        status, body = _post(url, {"layout": str(root / "layout.json"), "seed": 1, "exam": 0, "files": [path]})
        assert status == 400
        assert body["error"].startswith("Fichier introuvable")


def test_unreadable_file(server, example_layout_file):
    root, url = server
    shutil.copy(example_layout_file, root / "layout.json")
    (root / "abime.pdf").write_bytes(b"%PDF-1.7 tronque")

    status, body = _post(url, {"layout": str(root / "layout.json"), "seed": 1, "exam": 0, "files": [str(root / "abime.pdf")]})

    assert status == 422
    assert body["error"] == "PDF illisible : abime.pdf"


def test_malformed_request(server):
    _, url = server
    assert _post(url, {"seed": "1"})[0] == 400
    assert _post(url, [1, 2])[0] == 400


def test_pages_to_review_or_with_the_id_grid_are_saved_as_images(server, example_pdf, example_layout_file):
    root, url = server
    shutil.copy(example_pdf, root / "scan.pdf")
    shutil.copy(example_layout_file, root / "layout.json")
    images = root / "scans" / "7" / "pages" / "3"

    status, body = _post(url, {"layout": str(root / "layout.json"), "seed": EXAMPLE_SEED, "exam": 0, "files": [str(root / "scan.pdf")], "images": str(images)})

    assert status == 200
    # Copies vierges : numéro d'élève absent, à vérifier sur la page qui porte la grille
    with_review = [p for p in body["pages"] if p["review"]]
    assert with_review and all(p["image"] == f"1-{p['filePage']}.png" for p in with_review)
    with_grid = [p for p in body["pages"] if any(b["kind"] == "id" for b in p.get("boxes", []))]
    assert with_grid and all("image" in p for p in with_grid), "le nom écrit sert à l'identification"
    assert all("image" not in p for p in body["pages"] if not p["review"] and p not in with_grid)
    saved = cv2.imread(str(images / with_review[0]["image"]), cv2.IMREAD_GRAYSCALE)
    assert saved.shape == (2376, 1680)  # A4 à 8 px/mm


def test_images_directory_stays_under_root(server, example_pdf, example_layout_file):
    root, url = server
    shutil.copy(example_pdf, root / "scan.pdf")
    shutil.copy(example_layout_file, root / "layout.json")

    for images in ("/tmp/ailleurs", str(root / ".." / "ailleurs"), str(root)):
        status, body = _post(url, {"layout": str(root / "layout.json"), "seed": 1, "exam": 0, "files": [str(root / "scan.pdf")], "images": images})
        assert (status, body["error"]) == (400, "Dossier refusé.")


def test_sort_and_split_over_http(server, example_pdf):
    root, url = server
    shutil.copy(example_pdf, root / "depot.pdf")

    status, body = _post(url, {"file": str(root / "depot.pdf"), "thumbs": str(root / "vignettes")}, "/sort")
    assert status == 200
    assert [p["thumb"] for p in body["pages"]] == ["1.png", "2.png", "3.png", "4.png"]
    assert (root / "vignettes" / "1.png").exists()

    pages = [{"file": str(root / "depot.pdf"), "page": n} for n in (3, 4)]
    status, body = _post(url, {"pages": pages, "output": str(root / "epreuve" / "tri.pdf")}, "/split")
    assert (status, body) == (200, {"pages": 2})

    # Jamais hors de la racine, jamais par-dessus un fichier existant
    for output in (str(root / ".." / "x.pdf"), str(root / "epreuve" / "tri.pdf"), str(root / "x.png")):
        assert _post(url, {"pages": pages, "output": output}, "/split")[0] == 400


def test_forced_copy_and_page(server, example_pdf, example_layout_file):
    root, url = server
    shutil.copy(example_pdf, root / "scan.pdf")
    shutil.copy(example_layout_file, root / "layout.json")
    request = {"layout": str(root / "layout.json"), "seed": 1, "exam": 0, "files": [str(root / "scan.pdf")]}

    status, body = _post(url, {**request, "forced": {"copy": 2, "page": 1}})
    assert status == 200
    assert {(p["status"], p["copy"], p["page"]) for p in body["pages"]} == {("ok", 2, 1)}
    assert _post(url, {**request, "forced": {"copy": "2"}})[0] == 400


def test_annotate_over_http(server, example_pdf):
    root, url = server
    shutil.copy(example_pdf, root / "scan.pdf")
    page = {"file": str(root / "scan.pdf"), "page": 1, "marks": [{"shape": "tick", "x": 20, "y": 50, "size": 4}], "texts": []}

    assert _post(url, {"pages": [page], "output": str(root / "annotees" / "c1.pdf")}, "/annotate") == (200, {"pages": 1})
    assert _post(url, {"pages": [{**page, "marks": [{"shape": "tick"}]}], "output": str(root / "annotees" / "c2.pdf")}, "/annotate")[0] == 400
