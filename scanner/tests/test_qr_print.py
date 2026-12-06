"""Test de lecture : les QR codes des copies générées se relisent après « impression ».

Les copies d'exemple (templates/typst/exemple.json) sont compilées par Typst puis
rendues en image comme par un scanner à 200 ppp, sans défaut. Les défauts de scan
(rotation, bruit, décalage) ont leurs propres tests.
"""

from conftest import EXAMPLE_SEED, rasterize

from tickly_scanner.pagecode import PageCode, parse
from tickly_scanner.qr import read_qr


def test_every_page_qr_is_read_back(example_pdf):
    pages = rasterize(example_pdf, dpi=200)
    codes = [parse(read_qr(image) or "", EXAMPLE_SEED) for image in pages]

    assert codes == [PageCode(0, 1, 1), PageCode(0, 1, 2), PageCode(0, 2, 1), PageCode(0, 2, 2)]


def test_low_resolution_scan_still_reads(example_pdf):
    # 150 ppp : réglage minimal conseillé à l'écran Impression (200 à 300 ppp)
    pages = rasterize(example_pdf, dpi=150)
    assert all(parse(read_qr(image) or "", EXAMPLE_SEED) is not None for image in pages)
