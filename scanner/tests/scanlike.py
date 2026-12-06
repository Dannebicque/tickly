"""Défauts de scan simulés, pour tester la lecture sans scanner.

Chaque fonction prend une page en niveaux de gris (fond blanc) et renvoie une nouvelle image.
Les valeurs par défaut restent dans ce qu'un copieur d'établissement produit couramment.
"""

from __future__ import annotations

import cv2
import numpy as np

WHITE = 255


def rotate(image: np.ndarray, degrees: float) -> np.ndarray:
    """Feuille posée de travers (le cadre de l'image grandit pour ne rien couper)."""
    height, width = image.shape
    matrix = cv2.getRotationMatrix2D((width / 2, height / 2), degrees, 1.0)
    cos, sin = abs(matrix[0, 0]), abs(matrix[0, 1])
    new_width, new_height = int(height * sin + width * cos), int(height * cos + width * sin)
    matrix[0, 2] += new_width / 2 - width / 2
    matrix[1, 2] += new_height / 2 - height / 2
    return cv2.warpAffine(image, matrix, (new_width, new_height), flags=cv2.INTER_LINEAR, borderValue=WHITE)


def shift(image: np.ndarray, dx: int, dy: int) -> np.ndarray:
    """Feuille décalée dans le chargeur : une marge disparaît, l'autre s'agrandit."""
    matrix = np.float32([[1, 0, dx], [0, 1, dy]])
    return cv2.warpAffine(image, matrix, (image.shape[1], image.shape[0]), borderValue=WHITE)


def scale(image: np.ndarray, factor: float) -> np.ndarray:
    """Impression ou scan « ajusté à la page »."""
    return cv2.resize(image, None, fx=factor, fy=factor, interpolation=cv2.INTER_AREA)


def perspective(image: np.ndarray, amount: float = 0.01) -> np.ndarray:
    """Feuille mal plaquée ou photographiée : un coin s'éloigne des autres."""
    height, width = image.shape
    source = np.float32([[0, 0], [width, 0], [0, height], [width, height]])
    target = source + np.float32([[0, 0], [-amount * width, amount * height], [0, 0], [0, 0]])
    matrix = cv2.getPerspectiveTransform(source, target)
    return cv2.warpPerspective(image, matrix, (width, height), borderValue=WHITE)


def noise(image: np.ndarray, sigma: float = 12.0, seed: int = 0) -> np.ndarray:
    """Grain du capteur et du papier."""
    rng = np.random.default_rng(seed)
    noisy = image.astype(np.float32) + rng.normal(0, sigma, image.shape)
    return np.clip(noisy, 0, 255).astype(np.uint8)


def blur(image: np.ndarray, size: int = 3) -> np.ndarray:
    """Mise au point imparfaite."""
    return cv2.GaussianBlur(image, (size, size), 0)


def gray_paper(image: np.ndarray, paper: int = 215, ink: int = 40) -> np.ndarray:
    """Papier recyclé ou scan sombre : le blanc devient gris, le noir s'éclaircit."""
    return (ink + image.astype(np.float32) * (paper - ink) / 255).astype(np.uint8)


def jpeg(image: np.ndarray, quality: int = 50) -> np.ndarray:
    """Compression forte, réglage « économie » de certains copieurs."""
    _, encoded = cv2.imencode(".jpg", image, [cv2.IMWRITE_JPEG_QUALITY, quality])
    return cv2.imdecode(encoded, cv2.IMREAD_GRAYSCALE)


def speck(image: np.ndarray, count: int = 400, seed: int = 1) -> np.ndarray:
    """Poussières et points noirs sur la vitre."""
    rng = np.random.default_rng(seed)
    result = image.copy()
    ys = rng.integers(0, image.shape[0], count)
    xs = rng.integers(0, image.shape[1], count)
    for y, x in zip(ys, xs):
        cv2.circle(result, (int(x), int(y)), int(rng.integers(1, 3)), 0, -1)
    return result


# --- Cases remplies par un élève ------------------------------------------------

def _box_px(box, dpi: int) -> tuple[int, int, int]:
    scale = dpi / 25.4
    return int(round(box.x * scale)), int(round(box.y * scale)), int(round(box.size * scale))


def fill(image: np.ndarray, box, dpi: int = 200, ink: int = 35) -> None:
    """Case noircie au stylo, comme demandé par les consignes (déborde un peu)."""
    x, y, side = _box_px(box, dpi)
    cv2.rectangle(image, (x + 2, y + 2), (x + side - 1, y + side - 1), ink, -1)


def scribble(image: np.ndarray, box, dpi: int = 200, ink: int = 50) -> None:
    """Case hachurée à la va-vite : traits serrés qui laissent du blanc."""
    x, y, side = _box_px(box, dpi)
    region = image[y : y + side, x : x + side]  # vue : les traits restent dans la case
    for offset in range(-side, side, 7):
        cv2.line(region, (offset, side), (offset + side, 0), ink, 2)


def tick(image: np.ndarray, box, dpi: int = 200, ink: int = 40) -> None:
    """Petite coche au lieu de noircir : ni vide ni cochée, l'enseignant tranche."""
    x, y, side = _box_px(box, dpi)
    cv2.line(image, (x + side // 4, y + side // 2), (x + side // 2, y + 3 * side // 4), ink, 3)
    cv2.line(image, (x + side // 2, y + 3 * side // 4), (x + 3 * side // 4, y + side // 4), ink, 3)
