// Copies d'une épreuve — Tickly
// Données : JSON préparé par App\Print\CopyBuilder, passé par `--input data=fichier.json`.
// Sans --input, compile exemple.json (2 copies) : `typst compile templates/typst/epreuve.typ`.
//
// Repères ArUco, grille du numéro étudiant et emplacement du QR code : repris tels
// quels de la maquette validée (copie.typ). Ils ne se touchent pas sans test de lecture.
#let data = json(sys.inputs.at("data", default: "exemple.json"))
#let exam = data.exam
#let k = if exam.large { 1.25 } else { 1 }

#set document(title: exam.title)
#set page(paper: "a4", margin: (top: 34mm, bottom: 26mm, left: 20mm, right: 20mm))
#set text(font: "Libertinus Serif", size: 10.5pt * k, lang: "fr")
#show math.equation: set text(font: "New Computer Modern Math")
#set par(spacing: 0.75em)

#let ink = black
#let soft = luma(110)
#let faint = luma(170)

// --- Texte avec formules, code et images (texte.typ) ---
#show raw: set text(font: "DejaVu Sans Mono", size: 0.88em)
#import "texte.typ": rich

// --- ArUco 4x4 (DICT_4X4_50), ids 0..3 : identiques à copie.typ ---------------
#let aruco-bits = (
  ("000000","010110","001010","000110","000100","000000"),
  ("000000","000000","011110","010010","010100","000000"),
  ("000000","000110","000110","000100","011010","000000"),
  ("000000","010010","010010","001000","001100","000000"),
)
#let aruco(id, size: 9mm) = {
  let c = size / 6
  box(width: size, height: size, {
    for (y, row) in aruco-bits.at(id).enumerate() {
      for (x, b) in row.clusters().enumerate() {
        if b == "0" { place(dx: x * c, dy: y * c, rect(width: c + 0.05mm, height: c + 0.05mm, fill: ink, stroke: none)) }
      }
    }
  })
}

// --- Où en est-on ? Copie, page dans la copie, page lue par la machine ---------
// Calculé à partir de marqueurs posés dans le flux : fiable en fond de page et en pied.
#let where() = {
  let p = here().page()
  let starts = query(<copy-start>).filter(m => m.location().page() <= p)
  if starts.len() == 0 { return none }
  let start = starts.last()
  let no = start.value
  let next = query(<copy-start>).filter(m => m.location().page() > p)
  let sheets = query(<sheet-start>).filter(m => m.value == no)
  let first = start.location().page()
  // La copie s'étend jusqu'à la suivante, page blanche de fin comprise
  let last = if next.len() > 0 { next.first().location().page() - 1 } else { counter(page).final().first() }
  (
    no: no,
    page: p - first + 1,
    total: last - first + 1,
    read: not exam.separate or (sheets.len() > 0 and p >= sheets.first().location().page()),
  )
}

// --- QR code de la page : modules préparés par App\Print\PageCode ---------------
// Une ligne de 0 et de 1 par rangée de modules, marge blanche comprise.
// Les modules noirs voisins d'une même rangée sont tracés d'un seul rectangle.
#let qr-code(rows, size: 18mm) = {
  let m = size / rows.len()
  box(width: size, height: size, fill: white, {
    for (y, row) in rows.enumerate() {
      let start = none
      for (x, b) in (row + "0").clusters().enumerate() {
        if b == "1" and start == none { start = x }
        if b == "0" and start != none {
          place(dx: start * m, dy: y * m, rect(width: (x - start) * m + 0.02mm, height: m + 0.02mm, fill: ink, stroke: none))
          start = none
        }
      }
    }
  })
}
#let qr-by-copy = data.copies.map(c => (c.no, c.qr)).to-dict()
#let page-qr(w) = {
  let codes = qr-by-copy.at(w.no)
  if w.page > codes.len() { panic("tickly:qr-pages:" + str(w.page)) }
  codes.at(w.page - 1)
}

#let edge = 8mm
#let msize = 9mm
#set page(
  background: context {
    let w = where()
    if w == none { return }
    if w.read {
      place(top + left, dx: edge, dy: edge, aruco(0, size: msize))
      place(top + right, dx: -edge, dy: edge, aruco(1, size: msize))
      place(bottom + left, dx: edge, dy: -edge, aruco(2, size: msize))
      place(bottom + right, dx: -edge, dy: -edge, aruco(3, size: msize))
      // QR d'identification de la page (App\Print\PageCode) : épreuve, copie, page, clé
      place(top + right, dx: -20mm, dy: 8mm, qr-code(page-qr(w)))
    }
    place(top + right, dx: if w.read { -40mm } else { -20mm }, dy: 9mm, align(right, text(size: 8pt, fill: soft, font: "DejaVu Sans Mono")[
      Copie #w.no \ Page #w.page / #w.total \ #exam.code
    ]))
    place(top + left, dx: 22mm, dy: 10mm, box(width: 100mm, text(size: 8.5pt, fill: soft)[
      *#exam.title*#if exam.date != "" [ · #exam.date]
    ]))
  },
  footer: context {
    let w = where()
    if w == none { return }
    set text(size: 8.5pt, fill: soft)
    line(length: 100%, stroke: 0.4pt + faint)
    v(-1mm)
    grid(columns: (1fr, auto, 1fr),
      align(left)[#if w.read [Ne rien écrire sur les repères noirs ni sur le QR code] else [Sujet : répondez sur la feuille réponse]],
      align(center)[*Page #w.page / #w.total*],
      align(right)[Copie n° #w.no],
    )
  },
)

// --- Briques --------------------------------------------------------------------
#let bsize = 4mm * k
// Position de chaque case lue par la machine : métadonnée <tk-box> (page, x, y, w en mm
// depuis le coin haut gauche), relevée par `typst query` après la génération (App\Print\CopyGenerator).
#let track(info) = context {
  let p = here().position()
  [#metadata(info + (page: p.page, x: p.x.mm(), y: p.y.mm())) <tk-box>]
}
#let cb(size: bsize, letter: none, info: none) = box(width: size, height: size, stroke: 0.9pt + ink, radius: 0.4mm, baseline: 0.6mm, {
  if info != none { place(top + left, track(info + (w: size.mm()))) }
  if letter != none { align(center + horizon, text(size: 6.5pt * k, fill: faint, font: "DejaVu Sans")[#letter]) }
})
#let filled = box(width: 3.5mm, height: 3.5mm, fill: ink, radius: 0.3mm, baseline: 0.5mm)
#let tag-multi = box(inset: (x: 1.5mm, y: 0.8mm), radius: 1mm, stroke: 0.6pt + ink, text(size: 8pt * k, weight: "bold")[◆ Plusieurs réponses possibles])
#let tag-single = box(inset: (x: 1.5mm, y: 0.8mm), radius: 1mm, stroke: 0.6pt + faint, text(size: 8pt * k, fill: soft)[Une seule réponse])
#let tag-open = box(inset: (x: 1.5mm, y: 0.8mm), radius: 1mm, stroke: 0.6pt + faint, text(size: 8pt * k, fill: soft)[Réponse rédigée])
#let points(q) = if exam.showPoints { text(size: 8.5pt * k, fill: soft)[#q.p pt] }

#let question-head(q) = grid(columns: (1fr, auto), column-gutter: 3mm,
  [*Question #q.n* #h(2mm) #if q.ty == "m" { tag-multi } else if q.ty == "u" { tag-single } else { tag-open }],
  points(q),
)

// Zone d'écriture et notation par l'enseignant d'une question rédigée
#let open-zone(q) = {
  box(width: 100%, height: q.l * 7.5mm, stroke: 0.6pt + soft, radius: 1mm)
  v(1mm)
  align(right, box(fill: luma(240), inset: 2mm, radius: 1mm, text(size: 8.5pt * k)[
    _Réservé à l'enseignant_ #h(2mm)
    #for v in q.steps [#cb(size: 3.6mm, info: (kind: "grade", q: q.n, value: v)) #v #h(2.5mm)]
  ]))
}

#let choices(q, boxes: true) = pad(left: 4mm, grid(
  columns: q.cols, row-gutter: 4.5mm, column-gutter: 4mm, align: left + horizon,
  ..q.a.enumerate().map(((i, a)) => box(inset: (right: 6mm), [
    #if boxes [#cb(info: (kind: "answer", q: q.n, a: i, ty: q.ty)) #h(1.5mm)]#text(weight: "bold")[#q.letters.at(i)#if not boxes [.]] #h(1mm) #rich(a, inline: true)
  ])),
))

// Question dans le sujet : cases à côté des réponses (inline) ou lettres seules (feuille séparée)
#let question(q) = block(breakable: false, above: 5mm, {
  question-head(q)
  v(1.5mm)
  rich(q.e)
  v(1.5mm)
  if q.ty == "o" {
    if exam.separate { text(size: 9pt * k, fill: soft)[Répondez dans le cadre prévu sur la feuille réponse.] } else { open-zone(q) }
  } else {
    choices(q, boxes: not exam.separate)
  }
})

#let section(item) = block(above: 7mm, below: 2mm, sticky: true, {
  if item.t.len() > 0 { text(size: 12.5pt * k, weight: "bold")[#rich(item.t)] }
  // Consigne de la section, sous le titre (ou seule : présentation du sujet)
  if item.at("x", default: ()).len() > 0 { block(above: 2mm, rich(item.x)) }
})

#let shared(item) = block(above: 5mm, width: 100%, inset: (left: 3mm, y: 1mm), stroke: (left: 1.2pt + soft), sticky: true, {
  if item.h.len() > 0 { text(weight: "bold")[#rich(item.h)]; parbreak() }
  rich(item.x)
})

// --- Identification (grille du numéro étudiant : identique à copie.typ) ----------
#let digits = exam.digits
#let idcell(d, column) = box(width: 4.6mm, height: 4.6mm, stroke: 0.8pt + ink, radius: 0.4mm, {
  place(top + left, track((kind: "id", digit: column, value: d, w: 4.6)))
  align(center + horizon, text(size: 7pt, fill: faint, font: "DejaVu Sans")[#d])
})

#let identification = block(stroke: 1pt + ink, radius: 2mm, inset: 4mm, width: 100%, breakable: false,
  grid(columns: (1fr, auto), column-gutter: 6mm,
    [
      #text(weight: "bold")[Identification]
      #v(1mm)
      #text(size: 9pt)[Nom]
      #box(width: 100%, height: 9mm, stroke: 0.6pt + soft, radius: 1mm)
      #v(1mm)
      #text(size: 9pt)[Prénom]
      #box(width: 100%, height: 9mm, stroke: 0.6pt + soft, radius: 1mm)
      #v(1mm)
      #text(size: 9pt)[Classe / groupe]
      #box(width: 50%, height: 7mm, stroke: 0.6pt + soft, radius: 1mm)
      #v(2mm)
      #block(fill: luma(240), inset: 2.5mm, radius: 1mm, text(size: 8.5pt)[
        *Numéro étudiant :* écrivez un chiffre par case en haut, puis noircissez la case correspondante dans chaque colonne. Exemple : #filled = case cochée.
      ])
    ],
    [
      #align(center, text(size: 9pt, weight: "bold")[Numéro étudiant (#digits chiffres)])
      #v(1mm)
      #grid(columns: digits, column-gutter: 1.4mm, row-gutter: 1.1mm,
        ..range(digits).map(_ => box(width: 4.6mm, height: 6mm, stroke: 0.8pt + ink)),
        ..range(10).map(d => range(digits).map(c => idcell(d, c))).flatten(),
      )
    ],
  )
)

#let instructions = block(width: 100%, inset: (left: 3mm), stroke: (left: 2pt + ink), above: 3mm, below: 4mm, {
  text(weight: "bold")[Consignes]
  set text(size: 9.5pt * k)
  set list(spacing: 1.2mm)
  list(
    [Utilisez un stylo *noir ou bleu foncé*. Noircissez entièrement la case : #filled. Ne faites pas de croix ni de rond.],
    [Pour corriger : effacez au correcteur blanc *sans redessiner la case*.],
    ..if exam.hasMultiple { ([Les questions marquées #tag-multi peuvent avoir zéro, une ou plusieurs bonnes réponses. Les autres ont exactement une bonne réponse.],) } else { () },
    ..exam.rules.map(rule => [#rule]),
    [Ne pliez pas la copie et n'écrivez pas dans les marges.],
  )
})

#let title-block(copy, subtitle) = align(center)[
  #text(size: 16pt * k, weight: "bold")[#exam.title]
  #v(-2mm)
  #text(size: 10pt * k, fill: soft)[#subtitle]
]

// --- Annexes ------------------------------------------------------------------------
#let appendix(a) = block(above: 6mm, width: 100%, {
  block(below: 2.5mm, sticky: true, text(weight: "bold")[Annexe #a.letter#if a.t.len() > 0 [ · #rich(a.t)]])
  rich(a.x)
})

// --- Feuille réponse séparée -----------------------------------------------------
// Numéro à gauche, cases à droite : une question à beaucoup de réponses (jusqu'à Z) passe à la ligne sous ses cases
#let sheet-row(q) = block(inset: (y: 1.4mm), breakable: false, grid(
  columns: (9mm * k, auto), column-gutter: 2mm, align: (right + top, left + top),
  pad(top: 0.6mm, text(weight: "bold")[#q.n]),
  par(leading: 2.4mm)[#for (i, l) in q.letters.enumerate() [#cb(letter: l, info: (kind: "answer", q: q.n, a: i, ty: q.ty)) #h(1.8mm)]#if q.ty == "m" { text(size: 8pt * k, weight: "bold")[◆] }],
))

#let answer-sheet(copy) = {
  title-block(copy, [Feuille réponse · Copie n° #copy.no])
  v(2mm)
  identification
  instructions
  let closed = copy.items.filter(i => i.k == "q" and i.ty != "o")
  if closed.len() > 0 {
    text(weight: "bold")[Réponses aux questions à cocher]
    v(1mm)
    columns(if exam.large { 1 } else { 2 }, gutter: 8mm, closed.map(sheet-row).join())
  }
  for q in copy.items.filter(i => i.k == "q" and i.ty == "o") {
    block(breakable: false, above: 5mm, {
      question-head(q)
      v(1.5mm)
      open-zone(q)
    })
  }
}

// --- Les copies -----------------------------------------------------------------
// Chaque copie, et la feuille réponse séparée, commence sur une page impaire :
// en recto verso, une feuille ne mélange jamais deux copies.
#for (ci, copy) in data.copies.enumerate() {
  if ci > 0 { pagebreak(to: "odd") }
  [#metadata(copy.no) <copy-start>]
  context [#metadata((copy: copy.no, page: here().page())) <tk-copy>]
  if exam.separate {
    title-block(copy, [Sujet · Copie n° #copy.no · #exam.questionCount questions#if exam.showPoints [, #exam.totalPoints points]])
    v(2mm)
  } else {
    title-block(copy, [#if exam.date != "" [#exam.date · ]#exam.questionCount questions#if exam.showPoints [ · #exam.totalPoints points]])
    v(2mm)
    identification
    instructions
  }
  for item in copy.items {
    if item.k == "sec" { section(item) } else if item.k == "grp" { shared(item) } else { question(item) }
  }
  // Annexes : les mêmes pour toutes les copies, sur une page à part après les questions
  let appendices = data.at("appendices", default: ())
  if appendices.len() > 0 {
    pagebreak()
    text(size: 12.5pt * k, weight: "bold")[Annexes]
    for a in appendices { appendix(a) }
  }
  v(6mm)
  align(center, text(size: 9pt, fill: soft)[— Fin du sujet. #if not exam.separate [Vérifiez votre numéro étudiant avant de rendre la copie.] —])
  if exam.separate {
    pagebreak(to: "odd")
    [#metadata(copy.no) <sheet-start>]
    answer-sheet(copy)
  }
}
