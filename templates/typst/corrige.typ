// Corrigé d'une épreuve — Tickly
// Données : JSON préparé par App\Print\AnswerKeyBuilder, passé par `--input data=fichier.json`.
#let data = json(sys.inputs.data)
#let exam = data.exam

#set document(title: "Corrigé : " + exam.title)
#set page(paper: "a4", margin: (top: 22mm, bottom: 20mm, x: 18mm),
  header: context {
    set text(size: 8.5pt, fill: luma(110))
    grid(columns: (1fr, auto), [#exam.title · corrigé], [#exam.code])
  },
  footer: context align(center, text(size: 8.5pt, fill: luma(110))[Page #counter(page).display() / #counter(page).final().first() · document réservé à l'enseignant]),
)
#set text(font: "Libertinus Serif", size: 10.5pt, lang: "fr")
#show math.equation: set text(font: "New Computer Modern Math")
#set par(spacing: 0.75em)

#let soft = luma(110)

// --- Texte avec formules et code : {t: texte}, {m: maths Typst}, {c: code, lang, b: bloc} ---
#show raw: set text(font: "DejaVu Sans Mono", size: 0.88em)
#let code-lang(s) = if s.lang == "" { none } else { s.lang }
#let rich(segments) = {
  for s in segments {
    if "c" in s {
      if s.b {
        block(width: 100%, fill: luma(244), stroke: 0.4pt + luma(200), inset: (x: 2.5mm, y: 2mm), radius: 1mm, breakable: false,
          raw(s.c, lang: code-lang(s), block: true))
      } else { raw(s.c, lang: code-lang(s)) }
    } else if "m" in s { math.equation(eval(s.m, mode: "math")) } else {
      let lines = s.t.split("\n")
      for (i, line) in lines.enumerate() {
        if i > 0 { linebreak() }
        line
      }
    }
  }
}

#align(center)[
  #text(size: 17pt, weight: "bold")[Corrigé : #exam.title]
  #if exam.date != "" [ \ #text(fill: soft)[#exam.date] ]
]

= Bonnes réponses du sujet
#text(fill: soft)[Questions dans l'ordre du sujet, total #exam.totalPoints points.]

#for q in data.questions {
  block(breakable: false, above: 4mm, {
    grid(columns: (8mm, 1fr, auto), column-gutter: 2mm,
      text(weight: "bold")[#q.n.],
      rich(q.e),
      text(size: 9pt, fill: soft)[#q.p pt],
    )
    pad(left: 10mm, top: 1mm, {
      if q.ty == "o" { text(fill: soft, style: "italic")[Question rédigée : note cochée par l'enseignant.] }
      else if q.ok.len() == 0 { text(fill: soft, style: "italic")[Aucune bonne réponse.] }
      else {
        for a in q.ok { [✓ #rich(a) \ ] }
      }
    })
  })
}

#let per-table = 15
#let count = if data.copies.len() > 0 { data.copies.first().cells.len() } else { 0 }

#if count > 0 {
  pagebreak()
  [= Lettres à cocher, copie par copie]
  text(fill: soft)[
    #if exam.shuffled [Questions numérotées comme sur chaque copie : l'ordre des questions ou des réponses change d'une copie à l'autre. ]
    #if exam.shuffledQuestions [Sous les lettres : le numéro de la question dans le sujet (q.). ]
    R : question rédigée. – : aucune case à cocher.
  ]
  for start in range(0, count, step: per-table) {
    let stop = calc.min(start + per-table, count)
    block(above: 5mm, table(
      columns: (auto,) + (1fr,) * (stop - start),
      align: center + horizon,
      stroke: 0.5pt + luma(170),
      inset: (x: 2pt, y: 4pt),
      fill: (x, y) => if y == 0 or x == 0 { luma(235) },
      table.header(text(weight: "bold")[Copie], ..range(start, stop).map(i => text(weight: "bold")[Q#(i + 1)])),
      ..data.copies.map(c => (text(font: "DejaVu Sans Mono", size: 8.5pt)[#c.no], ..range(start, stop).map(i => {
        text(font: "DejaVu Sans", size: 9pt)[#c.cells.at(i)]
        if exam.shuffledQuestions { linebreak(); text(size: 8pt, fill: soft)[q. #c.subject.at(i)] }
      }))).flatten(),
    ))
  }
}
