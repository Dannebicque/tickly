"""QR code d'une page de copie : même format que App\\Print\\PageCode (PHP).

Contenu : ``TK1:E42:C12:P3:B47C33`` (épreuve, copie, page, clé d'intégrité).
La clé est un HMAC-SHA256 tronqué à 6 caractères, calculé avec la graine de l'épreuve.
Toute évolution du format change le préfixe (TK2) et garde la lecture des anciennes copies.
"""

from __future__ import annotations

import hashlib
import hmac
import re
from dataclasses import dataclass

PREFIX = "TK1"
_PATTERN = re.compile(r"^TK1:E(\d{1,10}):C(\d{1,5}):P(\d{1,3}):([0-9A-F]{6})$")


@dataclass(frozen=True)
class PageCode:
    exam: int
    copy: int
    page: int


def _check(payload: str, seed: int) -> str:
    key = f"tickly-qr:{seed}".encode()
    return hmac.new(key, payload.encode(), hashlib.sha256).hexdigest()[:6].upper()


def content(exam: int, seed: int, copy: int, page: int) -> str:
    payload = f"E{exam}:C{copy}:P{page}"
    return f"{PREFIX}:{payload}:{_check(payload, seed)}"


def parse(text: str, seed: int) -> PageCode | None:
    """Relit un contenu ; None s'il n'est pas au format ou si la clé ne correspond pas."""
    match = _PATTERN.match(text)
    if match is None:
        return None
    exam, copy, page, check = match.groups()
    payload = f"E{exam}:C{copy}:P{page}"
    if not hmac.compare_digest(_check(payload, seed), check):
        return None
    return PageCode(int(exam), int(copy), int(page))
