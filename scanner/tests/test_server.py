"""Service HTTP du conteneur « scanner » : même lecture que la ligne de commande, chemins confinés."""

from __future__ import annotations

import json
import shutil
import threading
import urllib.error
import urllib.request
from http.server import HTTPServer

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


def _post(url: str, body: object) -> tuple[int, dict]:
    request = urllib.request.Request(url + "/read", data=json.dumps(body).encode(), headers={"Content-Type": "application/json"})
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
