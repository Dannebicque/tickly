"""Position des cases de chaque page, relevée par Typst à la génération des copies.

Le fichier de mise en page est écrit par App\\Print\\CopyGenerator :

    {"boxes": [...], "copies": [...]}

- ``boxes`` : les métadonnées ``<tk-box>`` de templates/typst/epreuve.typ, une par case lue :
  ``kind`` (answer, id, grade), page absolue du PDF, ``x``, ``y``, ``w`` en mm depuis le coin
  haut gauche de la page, et selon le cas ``q`` (numéro de question sur la copie), ``a``
  (rang de la réponse, 0 pour A), ``ty`` (u, m), ``digit`` et ``value`` ;
- ``copies`` : les métadonnées ``<tk-copy>``, numéro de copie et page absolue où elle commence.
"""

from __future__ import annotations

import json
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any


@dataclass(frozen=True)
class Box:
    kind: str  # answer : case de réponse ; id : grille du numéro étudiant ; grade : note de l'enseignant
    x: float
    y: float
    size: float
    question: int | None = None
    answer: int | None = None
    type: str | None = None  # u : une seule réponse, m : plusieurs
    digit: int | None = None  # colonne du numéro étudiant
    value: str | None = None  # chiffre (id) ou note (grade)


@dataclass
class Layout:
    # (copie, page dans la copie) -> cases de la page
    pages: dict[tuple[int, int], list[Box]] = field(default_factory=dict)

    @classmethod
    def from_query(cls, boxes: list[dict[str, Any]], copies: list[dict[str, Any]]) -> Layout:
        starts = sorted((int(c["page"]), int(c["copy"])) for c in copies)
        layout = cls()
        for raw in boxes:
            absolute = int(raw["page"])
            first, copy = max((s for s in starts if s[0] <= absolute), default=(1, 0))
            key = (copy, absolute - first + 1)
            layout.pages.setdefault(key, []).append(
                Box(
                    kind=raw["kind"],
                    x=float(raw["x"]),
                    y=float(raw["y"]),
                    size=float(raw["w"]),
                    question=raw.get("q"),
                    answer=raw.get("a"),
                    type=raw.get("ty"),
                    digit=raw.get("digit"),
                    value=None if raw.get("value") is None else str(raw["value"]),
                )
            )
        return layout

    @classmethod
    def load(cls, path: Path) -> Layout:
        data = json.loads(path.read_text(encoding="utf-8"))
        return cls.from_query(data["boxes"], data["copies"])

    def boxes(self, copy: int, page: int) -> list[Box]:
        return self.pages.get((copy, page), [])

    def page_count(self, copy: int) -> int:
        """Pages de la copie qui ont des cases (0 si la copie n'existe pas)."""
        return max((page for c, page in self.pages if c == copy), default=0)
