# Compatibilité AMC-TXT

Objectif : un sujet écrit pour Auto Multiple Choice au format AMC-TXT s'importe dans Tickly et s'imprime comme dans AMC, sans exécuter de LaTeX (la copie est composée par Typst). Ce qui n'a pas d'équivalent est retiré et **signalé après l'import**, jamais perdu en silence.

Code : `src/Format/AmcTxtImporter.php` (lecture), `src/Format/LatexText.php` (texte LaTeX → mise en forme de Tickly), `src/Format/AmcTxtExporter.php` (écriture). Exemple complet : `tests/Fixtures/import/amc-latex-style.txt`.

## Réglages d'en-tête

| Réglage | Dans Tickly |
| --- | --- |
| `ShuffleQuestions` | Repris : mélange des questions de l'épreuve, combiné à l'option `shuffle` de chaque groupe |
| `SeparateAnswerSheet` | Repris : feuille réponse séparée (1) ou « Réponses dans le sujet » (0) |
| `Code` | Repris : chiffres du numéro d'élève (4 à 12, sinon signalé) |
| `Presentation` | Repris : texte en tête du sujet (section sans titre, avec consigne) |
| `DefaultScoringS`, `DefaultScoringM` | Repris : barèmes détaillés de l'épreuve |
| `CompleteMulti` | Signalé si différent de 0 : Tickly n'ajoute pas la case « Aucune de ces réponses » |
| `Lang`, `PaperSize: A4`, `LaTeX`, `LaTeXEngine`, `xltxtra`, `Font`, `ManualDuplex`, `SingleSided`, `RandomSeed`, `BoxColor`, `ArabicFont` | Sans objet, ignorés sans message (Tickly imprime en A4, chaque copie sur une page impaire) |
| `Title` | Signalé : le titre de l'épreuve reste celui saisi dans Tickly |
| `AnswerSheetTitle`, `AnswerSheetPresentation`, `AnswerSheetColumns`, `L-*` (libellés), `NameField*`, `TitleWidth`, `CodeDigitsDirection` | Signalés : la feuille réponse et l'identification ont la mise en page de Tickly |
| `LaTeX-Preambule`, `LaTeX-BeginDocument`, `LaTeX-BeginCopy`, `LaTeX-EndCopy`, `PDF-BeginCopy`, `PDF-EndCopy`, `PackageOptions`, `Disable` | Signalés : pas de LaTeX exécuté ; `\scoring{SUF=…}` a son propre message (note finale) |
| `Columns`, `QuestionBlocks`, `Pages`, `Arabic`, `PreAssociation*` | Signalés |

## Groupes et questions

| Élément | Dans Tickly |
| --- | --- |
| `*( … *)` | Section ; le gras en tête de ligne (`\textbf{…}` ou `[*…*]`) devient le titre, la suite la consigne |
| Texte sur les lignes suivant `*(`, avant la 1re question | Texte commun et questions rattachées (cas pratique) |
| `[shuffle=false]` / `[shuffle=true]` | Repris : section « dans l'ordre » ou mélangée |
| `[columns=…]`, `[needspace=…]` | Ignorés (disposition choisie par Tickly), un message pour `columns` |
| `[numquestions=…]`, `[custom]`, `[cut]` | Signalés : Tickly imprime toutes les questions du groupe |
| Texte après `*)` | `\newpage` retiré et compté ; un texte est signalé avec sa ligne |
| `*`, `**`, `*<lines=…>` | Question à une réponse, plusieurs réponses, rédigée : `lines`, `lineheight` (cm, mm, pt ; 1 cm si absent, comme AMC) et `dots` repris |
| `[ordered]` | Repris : réponses dans l'ordre sur toutes les copies |
| `[columns=…]`, `[horiz]` | Ignorés, un message : Tickly choisit la disposition d'après la longueur des réponses |
| `[id=…]`, `[name=…]` | Ignorés sans message |
| `[indicative]`, `[group=…]`, `[next]`, `[first]`, `[last]` | Signalés (« Options AMC non reprises ») |
| Barèmes `{…}` des questions et des réponses | Repris (voir `docs/specs/bareme.md`, § 8) |
| Images `!…!`, `\includegraphics` | Retirées, comptées : à ajouter dans l'éditeur |
| `[verbatim] … [/verbatim]` | Bloc de code |

## Texte (LaTeX et balises AMC)

Traduits : `\textbf`, `\mathbf`, `{\bf …}`, `{\bfseries …}` (gras) ; `\emph`, `\textit`, `\textsl`, `{\em …}`, `{\it …}` (italique) ; `\texttt`, `\verb`, `\path` (code) ; `[*…*]`, `[_…_]`, `[|…|]`, `[[…]]` ; formules `$…$`, `$$…$$`, `\(…\)`, `\[…\]` (gardées pour KaTeX et Typst) ; `\par`, `\\`, `\newline`, ligne vide (saut de ligne) ; `itemize`, `enumerate` (puces) ; `verbatim`, `lstlisting` (bloc de code) ; `\textasciitilde`, `\textbackslash`, `\&`, `\%`, `\_`, `\#`, `\$`, `~`, `\og`, `\fg`, `--`, `---`, ` `` `, `''`, accents `\'e`, `\c{c}`… ; `[/…/]`, `\underline`, `\textsc`, `\textsf`, `\mbox`, `\url` (texte seul) ; `\href`, `\footnote` (texte entre parenthèses).

Retirés et comptés dans « Mise en page LaTeX retirée » : `\vspace`, `\hspace`, `\noindent`, `\newpage`, `\clearpage`, `\smallskip`…, `\centering`, tailles (`\small`…), familles (`\sffamily`…), `\hrule`, `\hline`, `\color`, `\setlength`, `\def`, `\newcommand`, environnements `center`, `minipage`… Les traits `\rule` ont leur propre message : pour faire écrire l'élève, une question à réponse rédigée.

Toute autre commande est retirée et son texte gardé (`\foo{bar}` → `bar`), avec le message « Commandes LaTeX inconnues ».

## Sujet LaTeX d'AMC (`.tex`)

Code : `src/Format/AmcLatexImporter.php`. Exemple : `tests/Fixtures/import/amc-latex.tex`.

Le fichier (document complet ou questions seules) est réécrit en AMC-TXT ligne par ligne, puis lu par `AmcTxtImporter` : même traduction des textes et des barèmes, mêmes contrôles. Chaque ligne réécrite garde sa ligne d'origine dans le `.tex`, si bien que les erreurs et remarques sont situées dans le fichier de l'enseignant ; le texte annoté rendu après un refus utilise des commentaires `% Tickly`.

| LaTeX d'AMC | Dans Tickly |
|---|---|
| `question`, `questionmult`, `questionmultx` | Question à une ou plusieurs réponses |
| `choices`, `choiceshoriz`, `reponses`, `reponseshoriz` ; option `[o]` | Réponses ; `[o]` : réponses dans l'ordre |
| `\correctchoice`, `\wrongchoice`, `\bonne`, `\mauvaise` | Réponses justes et fausses |
| `\bareme{…}`, `\scoring{…}` (question ou réponse qui le précède) | Barèmes traduits comme en AMC-TXT |
| `\AMCOpen{lines=4,lineheight=0.8cm,dots=false}{…\scoring{2}}` | Réponse rédigée, points = case la plus haute ; lignes, hauteur et pointillés repris (une ligne de 1 cm par défaut, comme AMC) |
| `\element{g}{…}`, `\insertgroup{g}`, `\section*{…}` juste avant | Section (titre), questions dans l'ordre sauf `\shufflegroup{g}` |
| `\insertgroup[n]{g}` | Toutes les questions reprises, avec un message (AMC en tire n au hasard) |
| `\baremeDefautS/M`, `\scoringDefaultS/M` | Barèmes par défaut de l'épreuve |
| `\AMCcodeGridInt{…}{n}`, `\AMCcode{…}{n}` | Numéro d'élève à n chiffres |
| `separateanswersheet`, `\AMCformBegin` | Feuille réponse séparée |
| `\AMCnumericChoices` | Réponse rédigée sur 2 lignes, avec une remarque |
| `\QuestionIndicative` | Question comptée, avec une remarque |
| En-tête de la copie, champ du nom, mise en page hors des questions | Non repris, un message le dit |

## Vérification avant enregistrement

L'import passe par « Vérifier » (`ExamController::import`, `templates/exam/_import_check.html.twig`) : questions reconnues, réponses justes, points, remarques situées par leur ligne et réglages repris, sans rien enregistrer. Le texte lu revient dans le champ pour être corrigé sur place ; le sujet converti au format texte de Tickly (`TicklyText::serialize`) se télécharge. Un fichier choisi à la création de l'épreuve est gardé en session et vérifié à l'ouverture de l'écran d'import.

## Non pris en charge (pistes)

- Lignes d'écriture dans une question à cocher (`\rule`) : pas d'équivalent ; une question rédigée à la suite fait l'affaire.
- Saut de page imposé (`\newpage`) et disposition des réponses en colonnes imposée.
- Tirage d'un nombre de questions par groupe (`numquestions`), questions indicatives (`indicative`).
- Case « Aucune de ces réponses n'est correcte » ajoutée d'office (`CompleteMulti`).
- Libellés et titre de la feuille réponse, champ du nom sur plusieurs lignes.
