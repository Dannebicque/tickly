# Charte graphique de Tickly

Version 1.0, validée le 6 décembre 2026. Ce document fait référence pour le logo, les couleurs, les polices et le ton. Les valeurs vivent dans [`assets/styles/tokens.css`](../assets/styles/tokens.css) ; la page `/design-system` montre les composants réels.

## 1. Logo

### L'idée

Le symbole « Repères » reprend les quatre repères d'angle que le scanner cherche sur chaque copie, autour d'une coche : *la copie a été lue et corrigée*. Il fait écho aux repères noirs de la copie imprimée sans pouvoir être confondu avec eux (voir § 1.5).

Le logotype est le mot « tickly », en minuscules, en Figtree ExtraBold (800), approche −0,02 em, vectorisé dans les fichiers SVG.

![Logo Tickly, version couleur](brand/logo/tickly-logo-couleur.svg)

### 1.1 Versions

| Version | Fichier | Couleurs | Usage |
|---|---|---|---|
| Couleur | [`tickly-logo-couleur.svg`](brand/logo/tickly-logo-couleur.svg) | Repères violet `#5b2fc9`, coche et mot encre `#121418` | Écran et documents sur fond clair |
| Sombre | [`tickly-logo-sombre.svg`](brand/logo/tickly-logo-sombre.svg) | Repères violet clair `#b9a3ff`, coche surligneur `#ffd166`, mot `#e8eaee` | Fond sombre (`#0e1116`, `#161b22`) |
| Monochrome | [`tickly-logo-mono.svg`](brand/logo/tickly-logo-mono.svg) | Noir | Copie imprimée, photocopie, tampon |
| Blanc | [`tickly-logo-blanc.svg`](brand/logo/tickly-logo-blanc.svg) | Blanc | Sur fond violet `#5b2fc9` uniquement |
| Symbole seul | `tickly-symbole-{couleur,sombre,mono,blanc}.svg` | Comme ci-dessus | Avatar, en-tête de copie, espaces réduits |
| Favicon / icône d'app | [`tickly-favicon.svg`](brand/logo/tickly-favicon.svg) | Tuile violette, repères blancs, coche surligneur, traits épaissis | Onglet, écran d'accueil, PWA |

Dans l'application, l'en-tête affiche le symbole (`templates/components/Logo.html.twig`, couleurs par les jetons `--logo-frame` et `--logo-tick`) suivi du mot « Tickly » en texte réel Figtree 800, affiché en minuscules par CSS et lisible par les lecteurs d’écran.

### 1.2 Zone de protection

Autour du logo, garder une marge libre égale à **x**, la longueur d'un bras de repère (¼ de la hauteur du symbole). Ni texte, ni bord, ni image dans cette zone.

### 1.3 Tailles minimales

| Version | Écran | Imprimé |
|---|---|---|
| Logo horizontal | 24 px de haut | 8 mm de haut |
| Symbole seul | 20 px | 6 mm |
| Favicon (tuile) | 16 px | non utilisé |

### 1.4 Usages à éviter

- Déformer, incliner, faire pivoter ou retracer le logo.
- Utiliser la version sombre sur fond clair : le surligneur sur blanc tombe à 1,44:1.
- Recolorer le symbole : vert, ambre et rouge sont réservés aux états (juste, à vérifier, erreur).
- Poser le logo sur un dégradé, une ombre ou une photo chargée.
- Retaper le nom dans une autre police : toujours utiliser les fichiers fournis.
- Empiéter sur la zone de protection.

### 1.5 Sur la copie imprimée

La copie reste en noir et blanc. Le symbole monochrome (6 mm) se place dans l'en-tête, **à l'écart des repères ArUco des coins**, pour que le scanner ne puisse jamais le confondre avec eux.

## 2. Couleurs

Couleur de marque : **encre violette**, clin d'œil à l'encre des copies d'école. Elle se distingue des trois couleurs d'état, et le jaune surligneur de la coche lui est complémentaire.

Contrastes WCAG 2.2 calculés sur le fond de page et sur le fond des panneaux. Seuils : 4,5:1 pour le texte, 3:1 pour les bordures, icônes et focus.

| Jeton | Rôle | Clair | Ratio sur `#ffffff` / `#f4f6f9` | Sombre | Ratio sur `#0e1116` / `#161b22` |
|---|---|---|---|---|---|
| `--color-ink` | Texte, coche du logo | `#121418` | 18,44 / 17,03 | `#e8eaee` | 15,70 / 14,36 |
| `--color-muted` | Texte secondaire | `#4a5260` | 7,87 / 7,27 | `#a9b1be` | 8,75 / 8,01 |
| `--color-accent` | Marque, liens, bouton principal, repères du logo | `#5b2fc9` | 7,79 / 7,20 | `#b9a3ff` | 8,78 / 8,03 |
| `--color-accent-bg` | Fond de sélection | `#efeaff` | accent dessus : 6,64 | `#241a42` | accent dessus : 7,49 |
| `--color-on-accent` | Texte sur bouton principal | `#ffffff` | 7,79 sur l'accent | `#0b1020` | 8,79 sur l'accent |
| `--color-highlight` | Surligneur : coche en sombre, mise en avant | `#ffd166` | jamais en texte (1,44) ; encre dessus : 12,79 | `#ffd166` | 13,12 / 12,00 |
| `--color-focus` | Anneau de focus | `#5b2fc9` | 7,79 / 7,20 | `#ffd166` | 13,12 / 12,00 |
| `--color-ok` | Réussite, réponse juste | `#0a7a43` | 5,42 / 5,00 | `#55c993` | 9,15 / 8,37 |
| `--color-warn` | À vérifier | `#8a5300` | 6,33 / 5,85 | `#ffc15e` | 11,74 / 10,74 |
| `--color-err` | Erreur (jamais dans le logo) | `#b42318` | 6,57 / 6,07 | `#ff8e85` | 8,52 / 7,79 |
| `--color-field-border` | Bordure de champ | `#7d8797` | 3,63 / 3,35 | `#646e7d` | 3,66 / 3,35 |

Règles :

- Aucune couleur en dur dans le code de l'interface : passer par les jetons.
- Jamais d'information portée par la seule couleur (icône, texte ou forme en plus).
- Le papier (`--paper-*`) reste blanc et noir en mode sombre, comme une vraie feuille.
- Le violet sert à l'action et à la marque, pas aux états : un résultat se lit en vert, ambre ou rouge.

## 3. Typographies

Toutes sous licence libre SIL OFL 1.1, servies par [Fontsource](https://fontsource.org) (aucun appel à un service tiers).

| Police | Usage | Graisses |
|---|---|---|
| **Figtree** | Interface, titres, logotype | 400, 500, 600, 800 |
| **Libertinus Serif** | Énoncés de la copie imprimée (Typst) et de son aperçu web | 400, 700 |
| Caveat | Écriture manuscrite simulée dans les maquettes seulement | 500, 600 |
| Pile système monospace | Code, identifiants, numéros de copie | |

Échelle (jetons `--text-*`) : 14 · 16 · 18 · 20 · 26–36 px, interligne 1,55. Texte courant jamais sous 14 px à l'écran ni sous 10 pt imprimé. Les maths de la copie utilisent New Computer Modern Math (Typst).

## 4. Ton éditorial

- Vouvoiement, phrases courtes, un verbe d'action par bouton.
- Les mots de la salle des profs : copie, épreuve, barème, élève. Pas « OMR », « parsing », « batch » ni « compilation ».
- Dire ce qui se passe et ce qu'il reste à faire, avec un nombre.
- Rassurer sans infantiliser : l'erreur vient de l'outil, pas de l'enseignant.
- Formulations épicènes plutôt que points médians.

| Plutôt | Que |
|---|---|
| 3 copies à vérifier avant de publier les notes. | Erreur de traitement OMR (3). |
| Générer les copies | Lancer le batch PDF |
| Cette case semble à moitié cochée. Vous tranchez ? | Ambiguïté détectée, intervention requise. |
| Les élèves de la classe | Les étudiant·e·s inscrit·e·s |

## 5. Applications

- **En-tête de l'application** : symbole 28 px + « Tickly » en Figtree 800, bouton principal violet. En sombre, repères violet clair et coche surligneur (automatique via les jetons).
- **Copie imprimée** : symbole monochrome 6 mm dans l'en-tête, Libertinus Serif pour les énoncés, aucun aplat de couleur.
- **E-mails** : tuile du favicon (PNG 40 px, joint au message) suivie de « Tickly » en texte réel, Figtree puis police système, bouton principal violet. Les messageries ignorant les jetons, `assets/styles/email.css` en recopie les valeurs claires et sombres (mêmes ratios). Détails : [e-mails.md](e-mails.md).
- **Favicon** : `public/favicon.svg` = `tickly-favicon.svg`, lisible sur onglets clairs et sombres.
- **Carte de partage** (1200 × 630) : fond violet `#5b2fc9`, logo blanc en haut à gauche, accroche en Figtree 800 blanc (7,79:1), un repère d'angle surligneur en bas à droite comme motif.

## 6. Fichiers sources

Les SVG sont dans [`docs/brand/logo/`](brand/logo/). Pour les regénérer (après un changement de couleur, par exemple) :

```bash
pip install fonttools
python3 docs/brand/generer-logos.py chemin/vers/Figtree-ExtraBold.ttf
```

Puis recopier `tickly-favicon.svg` dans `public/favicon.svg`.

## 7. Décisions

| Date | Décision |
|---|---|
| 6 déc. 2026 | Symbole « Repères » retenu parmi quatre pistes (case cochée, copie, t-coche, repères). |
| 6 déc. 2026 | Couleur de marque encre violette `#5b2fc9` / `#b9a3ff` à la place du bleu `#0a4fdb`, jugé trop courant ; pétrole écarté (trop proche du vert « juste » en sombre). |
| 6 déc. 2026 | Polices : Figtree et Libertinus Serif confirmées. |
| 6 déc. 2026 | Bordure de champ assombrie (`#8a94a3` → `#7d8797`, `#5b6573` → `#646e7d`) : l'ancienne valeur échouait au 3:1 sur les panneaux. |
