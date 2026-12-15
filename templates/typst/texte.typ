// Textes du sujet (énoncés, réponses, textes communs), partagés par epreuve.typ et corrige.typ.
// Morceaux préparés par App\Typst\LatexToTypst::segments() :
//   {t: texte}, {m: maths Typst}, {c: code, lang, b: bloc}, {i: chemin de l'image, alt: texte alternatif}
//   texte et maths peuvent porter w: "b" (gras) ou "i" (italique)
// Chaque gabarit pose lui-même : #show raw: set text(font: "DejaVu Sans Mono", size: 0.88em)

#let code-lang(s) = if s.lang == "" { none } else { s.lang }

// Image à sa taille naturelle, réduite pour tenir dans la largeur disponible et dans max-h de haut
#let picture(s, max-h) = layout(size => {
  let natural = measure(image(s.i))
  let w = calc.min(size.width, max-h * (natural.width / natural.height))
  image(s.i, alt: s.alt, width: w)
})

// inline : dans une réponse, l'image reste dans la ligne et plus petite
#let rich(segments, inline: false) = {
  for s in segments {
    if "i" in s {
      if inline { box(picture(s, 2.5cm), baseline: 20%) } else { block(above: 2mm, below: 2mm, picture(s, 6.5cm)) }
    } else if "c" in s {
      if s.b {
        block(width: 100%, fill: luma(244), stroke: 0.4pt + luma(200), inset: (x: 2.5mm, y: 2mm), radius: 1mm, breakable: false,
          raw(s.c, lang: code-lang(s), block: true))
      } else { raw(s.c, lang: code-lang(s)) }
    } else {
      let body = if "m" in s { math.equation(eval(s.m, mode: "math")) } else {
        let lines = s.t.split("\n")
        for (i, line) in lines.enumerate() {
          if i > 0 { linebreak() }
          line
        }
      }
      let style = s.at("w", default: "")
      if style == "b" { strong(body) } else if style == "i" { emph(body) } else { body }
    }
  }
}
