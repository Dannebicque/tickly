// Maquette de copie d'examen imprimée — Tickly (maquette validée, déc. 2026)
// Rendu : `bin/console app:copie:rendre` ou `typst compile templates/typst/copie.typ`.
// Les valeurs passées par --input (sys.inputs) remplacent les valeurs d'exemple.
#set document(title: "Maquette copie d'examen")
#set page(paper: "a4", margin: (top: 34mm, bottom: 26mm, left: 20mm, right: 20mm))
#set text(font: "Libertinus Serif", size: 10.5pt, lang: "fr")
#show math.equation: set text(font: "New Computer Modern Math")

#set par(spacing: 0.75em)
#let ink = black
#let soft = luma(110)
#let faint = luma(170)

// --- ArUco 4x4 (DICT_4X4_50), ids 0..3 --------------------------------------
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

#let total-pages = 2
#let copy-no = sys.inputs.at("copie", default: "0007")

// --- Repères, QR et pied de page posés sur chaque page ----------------------
#let edge = 8mm
#let msize = 9mm
#set page(
  background: context {
    let p = here().page()
    place(top + left, dx: edge, dy: edge, aruco(0, size: msize))
    place(top + right, dx: -edge, dy: edge, aruco(1, size: msize))
    place(bottom + left, dx: edge, dy: -edge, aruco(2, size: msize))
    place(bottom + right, dx: -edge, dy: -edge, aruco(3, size: msize))
    // QR code d'identification de la page
    place(top + right, dx: -20mm, dy: 8mm, box(width: 18mm, height: 18mm, image("qr" + str(p) + ".svg", width: 18mm)))
    place(top + right, dx: -40mm, dy: 9mm, align(right, text(size: 8pt, fill: soft, font: "DejaVu Sans Mono")[
      Copie #copy-no \ Page #p / #total-pages \ E2026-042
    ]))
    // Bandeau titre court en haut à gauche
    place(top + left, dx: 22mm, dy: 10mm, text(size: 8.5pt, fill: soft)[
      *DS n°3 — Probabilités* · Terminale spé maths · 12/01/2027
    ])
  },
  footer: context {
    let p = here().page()
    set text(size: 8.5pt, fill: soft)
    line(length: 100%, stroke: 0.4pt + faint)
    v(-1mm)
    grid(columns: (1fr, auto, 1fr),
      align(left)[Ne rien écrire sur les repères noirs ni sur le QR code],
      align(center)[*Page #p / #total-pages*],
      align(right)[Copie n° #copy-no],
    )
  },
)

// --- Briques ------------------------------------------------------------------
#let cb(size: 4mm) = box(width: size, height: size, stroke: 0.9pt + ink, radius: 0.4mm, baseline: 0.6mm)
#let choice(letter, body) = box(inset: (right: 6mm), [#cb() #h(1.5mm) #text(weight: "bold")[#letter] #h(1mm) #body])
#let tag-multi = box(inset: (x: 1.5mm, y: 0.8mm), radius: 1mm, stroke: 0.6pt + ink, text(size: 8pt, weight: "bold")[◆ Plusieurs réponses possibles])
#let tag-single = box(inset: (x: 1.5mm, y: 0.8mm), radius: 1mm, stroke: 0.6pt + faint, text(size: 8pt, fill: soft)[Une seule réponse])

#let qcount = counter("q")
#let question(multi: false, points: 1, body, choices, cols: 2) = block(breakable: false, above: 5mm, {
  qcount.step()
  grid(columns: (1fr, auto), column-gutter: 3mm,
    [*Question #context qcount.display()* #h(2mm) #if multi { tag-multi } else { tag-single }],
    text(size: 8.5pt, fill: soft)[#points pt],
  )
  v(1.5mm)
  body
  v(1.5mm)
  pad(left: 4mm, grid(columns: cols, row-gutter: 4.5mm, column-gutter: 4mm, align: left + horizon,
    ..choices.enumerate().map(((i, c)) => choice("ABCDEFGH".at(i), c))))
})

// --- Page 1 : en-tête ---------------------------------------------------------
#align(center)[
  #text(size: 16pt, weight: "bold")[Devoir surveillé n°3 — Probabilités conditionnelles]
  #v(-2mm)
  #text(size: 10pt, fill: soft)[Lycée Jean-Moulin · Terminale spécialité mathématiques · Durée : 55 min · Calculatrice autorisée (mode examen)]
]

#v(2mm)

// --- Bloc identification ------------------------------------------------------
#let digits = 8
#let idcell(d) = box(width: 4.6mm, height: 4.6mm, stroke: 0.8pt + ink, radius: 0.4mm,
  align(center + horizon, text(size: 7pt, fill: faint, font: "DejaVu Sans")[#d]))

#block(stroke: 1pt + ink, radius: 2mm, inset: 4mm, width: 100%,
  grid(columns: (1fr, auto), column-gutter: 6mm,
    // Nom / prénom manuscrits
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
        *Numéro étudiant :* écrivez un chiffre par case en haut, puis noircissez la case correspondante dans chaque colonne. Exemple : #box(width: 3.5mm, height: 3.5mm, fill: ink, radius: 0.3mm, baseline: 0.5mm) = case cochée.
      ])
    ],
    // Grille numéro étudiant
    [
      #align(center, text(size: 9pt, weight: "bold")[Numéro étudiant (#digits chiffres)])
      #v(1mm)
      #grid(columns: digits, column-gutter: 1.4mm, row-gutter: 1.1mm,
        ..range(digits).map(_ => box(width: 4.6mm, height: 6mm, stroke: 0.8pt + ink)),
        ..range(10).map(d => range(digits).map(_ => idcell(d))).flatten(),
      )
    ],
  )
)

// --- Consignes ----------------------------------------------------------------
#v(3mm)
#block(width: 100%, inset: (left: 3mm), stroke: (left: 2pt + ink))[
  #text(weight: "bold")[Consignes]
  #set text(size: 9.5pt)
  #set list(spacing: 1.2mm)
  - Utilisez un stylo *noir ou bleu foncé*. Noircissez entièrement la case : #box(width: 3.5mm, height: 3.5mm, fill: ink, radius: 0.3mm, baseline: 0.5mm). Ne faites pas de croix ni de rond.
  - Pour corriger : effacez au correcteur blanc *sans redessiner la case*.
  - Les questions marquées #tag-multi peuvent avoir zéro, une ou plusieurs bonnes réponses. Les autres ont exactement une bonne réponse.
  - Mauvaise réponse : 0 point (pas de point négatif). Ne pliez pas la copie et n'écrivez pas dans les marges.
]

// --- Questions ----------------------------------------------------------------
#question(points: 1, [
  On lance un dé équilibré à six faces. Quelle est la probabilité d'obtenir un nombre pair ?
], (
  $display(1/6)$, $display(1/3)$, $display(1/2)$, $display(2/3)$,
))

#question(multi: true, points: 2, [
  Soient $A$ et $B$ deux événements avec $P(A) > 0$. Parmi les égalités suivantes, lesquelles sont toujours vraies ?
], (
  $P_A (B) = display(P(A inter B) / P(A))$,
  $P(A union B) = P(A) + P(B)$,
  $P(overline(A)) = 1 - P(A)$,
  $P(A inter B) = P(A) times P(B)$,
))

#question(points: 1, [
  Une variable aléatoire $X$ suit la loi binomiale $cal(B)(10 ; "0,3")$. Que vaut $E(X)$ ?
], (
  $"0,3"$, $3$, $7$, $"2,1"$,
))

#pagebreak()

// --- Page 2 -------------------------------------------------------------------
#question(points: "1,5", cols: 1, [
  On considère la fonction de densité $f(x) = lambda e^(-lambda x)$ sur $[0 ; +infinity[$. Laquelle des expressions suivantes vaut $P(X > 2)$ ?
], (
  $integral_0^2 lambda e^(-lambda x) dif x$,
  $e^(-2 lambda)$,
  $1 - e^(-2 lambda)$,
  $lim_(t -> +infinity) integral_0^t lambda e^(-lambda x) dif x$,
))

#question(multi: true, points: 2, [
  Dans un arbre pondéré, on lit $P(A) = "0,4"$, $P_A (B) = "0,5"$ et $P_(overline(A)) (B) = "0,25"$. Cochez les affirmations exactes.
], (
  [$P(B) = "0,35"$],
  [$P(A inter B) = "0,2"$],
  [$A$ et $B$ sont indépendants],
  [$P_B (A) = display(4/7)$],
))

#question(points: 1, [
  Combien d'anagrammes distinctes du mot « MATHS » existe-t-il ?
], (
  $5$, $25$, $120$, $3125$,
))

// --- Question ouverte avec zone de notation enseignant -----------------------
#block(breakable: false, above: 5mm)[
  #qcount.step()
  #grid(columns: (1fr, auto), column-gutter: 3mm,
    [*Question #context qcount.display()* #h(2mm) #box(inset: (x: 1.5mm, y: 0.8mm), radius: 1mm, stroke: 0.6pt + faint, text(size: 8pt, fill: soft)[Réponse rédigée])],
    text(size: 8.5pt, fill: soft)[2 pt],
  )
  #v(1.5mm)
  Justifiez que $P(B) = "0,35"$ dans la situation de la question 5.
  #v(1.5mm)
  #box(width: 100%, height: 30mm, stroke: 0.6pt + soft, radius: 1mm)
  #v(1mm)
  #align(right, box(fill: luma(240), inset: 2mm, radius: 1mm, text(size: 8.5pt)[
    _Réservé à l'enseignant_ #h(2mm)
    #for v in ("0", "0,5", "1", "1,5", "2") [#cb(size: 3.6mm) #v #h(2.5mm)]
  ]))
]

#v(1fr)
#align(center, text(size: 9pt, fill: soft)[— Fin du sujet. Vérifiez votre numéro étudiant avant de rendre la copie. —])
