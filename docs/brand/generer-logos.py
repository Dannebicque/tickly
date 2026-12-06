#!/usr/bin/env python3
"""Génère les fichiers SVG du logo Tickly (piste « Repères », encre violette).

Le logotype est le mot « tickly » en Figtree ExtraBold (SIL OFL 1.1), vectorisé :
les SVG ne dépendent d'aucune police installée.

Usage : pip install fonttools
        python3 docs/brand/generer-logos.py chemin/vers/Figtree-ExtraBold.ttf
(le TTF est disponible sur Google Fonts ou dans le dépôt officiel de Figtree).
Les fichiers sont écrits dans docs/brand/logo/.
"""
import os
import sys

from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont

# Couleurs de la charte (docs/charte-graphique.md)
VIOLET = '#5b2fc9'        # accent clair
VIOLET_CLAIR = '#b9a3ff'  # accent sombre
ENCRE = '#121418'
ENCRE_CLAIRE = '#e8eaee'
SURLIGNEUR = '#ffd166'
BLANC = '#ffffff'
NOIR = '#000000'

CORNERS = ('M6 20V8a2 2 0 0 1 2-2h12', 'M44 6h12a2 2 0 0 1 2 2v12',
           'M58 44v12a2 2 0 0 1-2 2H44', 'M20 58H8a2 2 0 0 1-2-2V44')
TICK = 'M19 33l9 9 18-20'


def symbol(frame, tick):
    s = ''.join(f'<path d="{d}" fill="none" stroke="{frame}" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>' for d in CORNERS)
    return s + f'<path d="{TICK}" fill="none" stroke="{tick}" stroke-width="7.5" stroke-linecap="round" stroke-linejoin="round"/>'


def favicon_body():
    # Tuile pleine, traits épaissis pour rester nets à 16 px
    corners = ('M7 20V7h13', 'M44 7h13v13', 'M57 44v13H44', 'M20 57H7V44')
    s = ''.join(f'<path d="{d}" fill="none" stroke="{BLANC}" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/>' for d in corners)
    s += f'<path d="{TICK}" fill="none" stroke="{SURLIGNEUR}" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"/>'
    return f'<rect width="64" height="64" rx="14" fill="{VIOLET}"/><g transform="translate(8 8) scale(0.75)">{s}</g>'


def word(font, text, x0, baseline, size, track=-0.02):
    glyphs, cmap = font.getGlyphSet(), font.getBestCmap()
    scale, x, parts = size / 1000, x0, []
    for ch in text:
        name = cmap[ord(ch)]
        pen = SVGPathPen(glyphs)
        glyphs[name].draw(TransformPen(pen, (scale, 0, 0, -scale, x, baseline)))
        parts.append(pen.getCommands())
        x += glyphs[name].width * scale + track * size
    return ' '.join(parts), x - x0 - track * size


def svg(w, h, body):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" width="{w}" height="{h}" '
            f'role="img" aria-label="Tickly"><title>Tickly</title>{body}</svg>\n')


def main():
    font = TTFont(sys.argv[1])
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'logo')
    os.makedirs(out, exist_ok=True)
    d, w = word(font, 'tickly', 80, 52, 64)
    width = int(80 + w + 2)
    variants = {
        'couleur': (VIOLET, ENCRE, ENCRE),
        'sombre': (VIOLET_CLAIR, SURLIGNEUR, ENCRE_CLAIRE),
        'mono': (NOIR, NOIR, NOIR),
        'blanc': (BLANC, BLANC, BLANC),
    }
    for name, (frame, tick, text) in variants.items():
        with open(f'{out}/tickly-symbole-{name}.svg', 'w') as f:
            f.write(svg(64, 64, symbol(frame, tick)))
        with open(f'{out}/tickly-logo-{name}.svg', 'w') as f:
            f.write(svg(width, 68, symbol(frame, tick) + f'<path d="{d}" fill="{text}"/>'))
    with open(f'{out}/tickly-favicon.svg', 'w') as f:
        f.write(svg(64, 64, favicon_body()))


if __name__ == '__main__':
    main()
