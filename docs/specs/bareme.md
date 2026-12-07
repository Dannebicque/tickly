# Spécification fonctionnelle du barème détaillé

Statut : référence pour l'implémentation du moteur `App\Grading\Rules` (décembre 2026).

Ce document décrit **ce que fait** le barème détaillé de Tickly, sans s'appuyer sur le code d'un autre logiciel. Il reprend les **notions** connues des utilisateurs d'Auto Multiple Choice (AMC), telles que les décrit sa documentation publique (chapitre « Barème », <https://amc-documentation-fa0416.gitlab.io/doc/scoring>) : points d'une bonne et d'une mauvaise réponse, non-réponse, réponse incohérente, tout ou rien, retrait par erreur, plancher, plafond, formule, héritage du général au particulier, note finale. Les noms et la syntaxe sont propres à Tickly, en français, pour être lisibles par un enseignant qui ne connaît pas AMC. La correspondance avec AMC sert seulement à l'import et à l'export AMC-TXT (§ 8).

Une implémentation conforme se vérifie par les exemples du § 9, qui sont aussi des tests.

## 1. Vocabulaire

- **Question à réponse unique** : l'élève doit cocher une case et une seule.
- **Question à plusieurs réponses** : l'élève coche toutes les cases qu'il pense justes (zéro, une ou plusieurs).
- **Réponse juste / fausse** : déclarée par l'enseignant dans le sujet.
- **Case bien traitée** : une réponse juste cochée, ou une réponse fausse laissée vide. Sinon la case est **une erreur** (réponse fausse cochée, ou réponse juste oubliée).
- **Points de la question** : le champ « points » de la question dans Tickly (2 par défaut). Il sert aux règles simples de l'épreuve et peut servir dans les valeurs du barème (variable `POINTS`).
- **Barème** : un texte de réglages `clé=valeur` séparés par des virgules, par exemple `juste=2, faux=-0.5, vide=0`.

Les questions rédigées (notées à la main) ne passent pas par ce barème.

## 2. Syntaxe d'un barème

- Réglages séparés par des virgules ; une virgule à l'intérieur de parenthèses ne sépare pas (`plafond=max(1, POINTS/2)`).
- Chaque réglage : `clé=valeur`. Les espaces autour des clés, des `=` et des valeurs sont ignorés. Un texte vide (ou fait d'espaces) est un barème vide.
- Les clés sont en minuscules, sans accent. Une clé inconnue est une erreur (§ 7).
- La **valeur** est une expression (§ 5). Un nombre décimal s'écrit avec un point (`0.5`), jamais avec une virgule.
- Une même clé donnée deux fois dans un barème : la dernière l'emporte.
- `formule` est la seule clé dont la valeur est gardée telle quelle et évaluée pour chaque copie ; les autres valeurs sont aussi évaluées pour chaque copie, avec les mêmes variables (§ 5.2).

### 2.1 Clés d'une question (épreuve, section ou question)

| Clé | Sens | Par défaut |
|---|---|---|
| `juste` | Réponse unique : points si la case cochée est une réponse juste. Plusieurs réponses, méthode « par case » : points par case bien traitée. | 1 |
| `faux` | Réponse unique : points si la case cochée est une réponse fausse. Plusieurs réponses, méthode « par case » : points par erreur. | 0 |
| `vide` | Points si aucune case n'est cochée. | 0 |
| `incoherent` | Réponse unique : points si plusieurs cases sont cochées. | 0 |
| `toutourien` | Méthode « tout ou rien » : cette valeur si toutes les cases sont bien traitées, 0 sinon. | — |
| `retrait` | Méthode « retrait par erreur » : on part de cette valeur et on retire `parerreur` par erreur. | — |
| `parerreur` | Points retirés par erreur avec `retrait`. | 1 |
| `formule` | Méthode « formule » : les points sont la valeur de l'expression. | — |
| `decalage` | Ajouté au résultat de la méthode, avant plancher et plafond. | 0 |
| `plancher` | Le résultat de la méthode ne descend pas en dessous. | aucun (0 avec `retrait`) |
| `plafond` | Le résultat de la méthode ne monte pas au-dessus. | aucun |
| `max` | Points maximum de la question, déclarés (sinon calculés, § 6). | calculé |

### 2.2 Clés d'une réponse

Une réponse peut avoir son propre barème, qui ne vaut que pour sa case :

| Clé | Question | Sens |
|---|---|---|
| `points` | Réponse unique | Points si cette réponse est la seule cochée ; remplace `juste` ou `faux` pour elle. |
| `juste` | Plusieurs réponses | Points de cette case quand elle est bien traitée (méthode « par case »). |
| `faux` | Plusieurs réponses | Points de cette case quand elle est une erreur (méthode « par case »). |

Toute autre clé au niveau d'une réponse est une erreur. `points` sur une question à plusieurs réponses, ou `juste`/`faux` sur une question à réponse unique, sont des erreurs. Avec une autre méthode que « par case », `juste` et `faux` d'une réponse sont sans effet.

## 3. Héritage : du général au particulier

Le barème d'une question est la superposition, dans cet ordre, de **niveaux** :

1. la **règle simple** de l'épreuve, traduite en barème (§ 3.2) ;
2. le barème détaillé de l'épreuve pour ce type de question (réponse unique ou plusieurs réponses) ;
3. le barème de la section pour ce type de question ;
4. le barème de la question.

Puis, pour chaque case, le barème de la réponse (§ 2.2).

Les niveaux vides sont ignorés. On applique les niveaux un par un :

1. Chaque clé donnée à un niveau remplace la valeur des niveaux précédents.
2. **Méthode** : `toutourien`, `retrait` et `formule` sont des clés de méthode. Un niveau qui en donne une fixe la méthode et efface les deux autres clés de méthode des niveaux précédents. Un niveau qui donne `juste` ou `faux` sans clé de méthode fixe la méthode « par case » et efface les trois clés de méthode des niveaux précédents. Un niveau qui donne deux clés de méthode est une erreur.
3. Les autres clés (`vide`, `incoherent`, `parerreur`, `decalage`, `plancher`, `plafond`, `max`) ne changent pas la méthode.

Sans clé de méthode, la méthode est « par case ».

### 3.1 Barème effectif

Le résultat de la superposition est le **barème effectif** de la question : un seul barème, qui donne les mêmes points. Il peut s'écrire en texte (clés dans l'ordre du tableau 2.1, seulement celles qui ont été données), pour l'aperçu et l'export.

### 3.2 Règles simples de l'épreuve

L'écran « Mise en page et barème » propose des règles en phrases. Elles valent ces barèmes (P : points de la question, pén. : la pénalité choisie) :

| Règle | Barème |
|---|---|
| Réponse unique | `juste=P, faux=-pén.` |
| Plusieurs réponses, tout ou rien | `toutourien=P` |
| Plusieurs réponses, au prorata des cases bien traitées | `juste=P/CASES, faux=0` |
| Plusieurs réponses, un point retiré par case fausse | `retrait=P` |
| Plusieurs réponses, question sans réponse juste | la règle ci-dessus, plus `vide=P` |

Avec ces barèmes, les notes sont exactement celles du calcul d'avant le barème détaillé (tests de non-régression).

## 4. Calcul des points d'une question

Entrées : le type (unique ou plusieurs), la liste des réponses avec, pour chacune, juste ou fausse et son barème de réponse, les niveaux de barème, les points de la question, et les cases cochées par l'élève (positions dans l'ordre du sujet, sans doublon).

### 4.1 Réponse unique

1. Aucune case cochée : `vide`. Fin (ni décalage, ni plancher, ni plafond). Motif : **vide**.
2. Plusieurs cases cochées : `incoherent`. Fin. Motif : **incohérent**.
3. Une case cochée :
   - méthode « formule » : la valeur de `formule` ;
   - méthode « tout ou rien » ou « retrait » : `toutourien` (ou `retrait`) si la case est juste, `faux` sinon. Sur une question à réponse unique, ces deux méthodes reviennent à « la bonne réponse vaut cette valeur » ;
   - méthode « par case » : la valeur `points` de la réponse si elle en a une, sinon `juste` si la case est juste, `faux` sinon.
4. On ajoute `decalage`, puis on applique `plancher` et `plafond` (§ 4.3).

### 4.2 Plusieurs réponses

1. Aucune case cochée : `vide`. Fin. Motif : **vide**. (Pour une question sans réponse juste, ne rien cocher est la bonne réponse : la règle simple met `vide=P`.)
2. Sinon, selon la méthode :
   - « par case » : somme, pour chaque case, de son `juste` si elle est bien traitée, de son `faux` si c'est une erreur. Le `juste` et le `faux` d'une case sont ceux de son barème de réponse s'il les donne, sinon ceux de la question ;
   - « tout ou rien » : `toutourien` s'il n'y a aucune erreur, 0 sinon ;
   - « retrait » : `retrait − parerreur × ERREURS` ;
   - « formule » : la valeur de `formule`.
3. On ajoute `decalage`, puis on applique `plancher` et `plafond`.

### 4.3 Plancher et plafond

Après le décalage : si `plancher` est défini et que le résultat est en dessous, il vaut `plancher` ; si `plafond` est défini et que le résultat est au-dessus, il vaut `plafond`. Avec la méthode « retrait », `plancher` vaut 0 quand il n'est pas donné. Quand l'un des deux a changé le résultat, motif : **borné**. Sinon motif : **normal**.

Si `plancher` est supérieur à `plafond`, le plafond l'emporte (on applique le plancher, puis le plafond).

### 4.4 Arrondi

Les points d'une question sont arrondis à 4 décimales (pour éviter 0,30000000000000004). La note finale a son propre arrondi (§ 10).

## 5. Expressions

### 5.1 Grammaire

- Nombres : `2`, `0.5`, `.5`. Pas de notation scientifique.
- Variables : lettres majuscules (§ 5.2). Une variable inconnue est une erreur.
- Opérateurs, du moins prioritaire au plus prioritaire :
  - `c ? a : b` (conditionnelle, associative à droite) ;
  - `||` ; `&&` ;
  - `==`, `!=`, `<`, `<=`, `>`, `>=` (valent 1 ou 0, non chaînables) ;
  - `+`, `-` ; `*`, `/`, `%` (reste) ;
  - `-x`, `+x`, `!x` (unaires) ;
  - `^` (puissance, associative à droite).
- Parenthèses.
- Fonctions : `min(a, b, …)`, `max(a, b, …)` (au moins un argument), `abs(x)`, `ent(x)` (partie entière vers le bas), `arrondi(x)` (au plus proche, demi vers le haut en valeur absolue).
- Une valeur est vraie si elle n'est pas nulle.
- Division ou reste par zéro : erreur « Division par zéro. ».
- Aucun appel à du code de la plateforme (pas d'`eval`) : l'expression est lue et calculée par Tickly.

### 5.2 Variables

Calculées pour la copie en cours :

| Variable | Valeur |
|---|---|
| `CASES` | nombre de réponses proposées |
| `ATTENDUES` | nombre de réponses justes |
| `COCHEES` | nombre de cases cochées |
| `BONNES` | réponses justes cochées |
| `MAUVAISES` | réponses fausses cochées |
| `OUBLIEES` | réponses justes non cochées |
| `ERREURS` | `MAUVAISES + OUBLIEES` |
| `POINTS` | points de la question |
| `UNIQUE` | 1 pour une question à réponse unique, 0 sinon |

Toutes les valeurs du barème (y compris `max`, `plancher`, `juste`…) sont des expressions évaluées avec ces variables. Pour `max` déclaré, les variables sont celles de la copie parfaite (§ 6).

## 6. Points maximum d'une question

- Si `max` est donné : sa valeur.
- Sinon, les points de la **copie parfaite** :
  - plusieurs réponses : exactement les réponses justes cochées (aucune case si la question n'a pas de réponse juste) ;
  - réponse unique : le meilleur résultat parmi « une seule case cochée », pour chaque case ; s'il n'y a aucune réponse, `vide`.

Ce maximum sert au total de l'épreuve, à la note finale et au corrigé.

## 7. Erreurs et contrôle

- **À la saisie** (formulaires, éditeur, import) : un barème est contrôlé avant d'être enregistré. Messages en français, un par problème, par exemple « Réglage inconnu : « bonus ». », « Valeur manquante pour « juste ». », « Deux méthodes dans le même barème : « toutourien » et « retrait ». », « Expression illisible pour « formule » : … ». Le contrôle évalue chaque valeur avec des variables d'exemple (toutes à 1, `CASES` à 4) pour détecter les fautes de syntaxe et les variables inconnues ; une division par zéro due aux valeurs d'exemple n'est pas une erreur de saisie.
- **Au calcul d'une copie** : si une expression ne peut pas être calculée (division par zéro…), la question vaut 0 avec le motif **erreur** et le message. Tickly la signale à l'enseignant (« barème impossible à calculer »).
- Les textes de barème font au plus 500 caractères.

## 8. Correspondance avec AMC (import et export AMC-TXT)

### 8.1 Traduction des réglages

| AMC | Tickly | Remarque |
|---|---|---|
| `b` | `juste` (question), `points` (réponse d'une question à réponse unique), `juste` (réponse d'une question à plusieurs réponses) | |
| `m` | `faux` | idem `b` pour les réponses |
| `v` | `vide` | |
| `e` | `incoherent` | |
| `d` | `decalage` | |
| `p` | `plancher` | |
| `P` | `plafond` | |
| `MAX` | `max` | |
| `mz=x` | `toutourien=x` | |
| `haut=x` | `retrait=x` | |
| `formula=…` | `formule=…` | variables traduites |

Variables : `N` → `CASES`, `NB` → `BONNES`, `NM` → `MAUVAISES`, `NBC` → `ATTENDUES`, `NMC` → `CASES-ATTENDUES`, `IS` → `UNIQUE`, `IMULT` → `(1-UNIQUE)`. Une variable sans équivalent rend le réglage intraduisible.

`DefaultScoringS` et `DefaultScoringM` d'un fichier AMC-TXT deviennent les barèmes détaillés de l'épreuve.

### 8.2 Non repris

Signalés à l'import (le réglage est ignoré et l'enseignant est prévenu) :

- variables définies par l'enseignant et conservées d'une question à l'autre (`set.x`, `setglobal.x`, `default.x`, `setx`, `requires.x`) ;
- points imposés (`force`, `bforce`, `mforce`) : utilisez `formule=` avec une valeur fixe ;
- notation automatique des questions numériques (`auto`) ;
- échelle inversée de la note finale (note maximale inférieure à la note d'une copie vide) ;
- variables d'AMC sans équivalent ci-dessus.

`haut` d'AMC fixe aussi un plancher à 0 ; c'est le cas de `retrait` (§ 4.3). Une valeur de `toutourien` ou de `retrait` d'AMC est traduite telle quelle, sans chercher à reproduire d'éventuels cas limites propres à AMC.

### 8.3 Export

L'export AMC-TXT écrit le barème effectif de chaque question (§ 3.1) traduit dans l'autre sens. `parerreur` différent de 1 n'a pas d'équivalent direct : il est exporté en `formula=`. Une variable Tickly sans équivalent AMC (`OUBLIEES`, `ERREURS`, `POINTS`, `COCHEES`) est remplacée par son expression en variables AMC quand c'est possible (`OUBLIEES` → `NBC-NB`, `ERREURS` → `NBC-NB+NM`, `COCHEES` → `NB+NM`, `POINTS` → sa valeur), sinon le réglage n'est pas exporté et l'enseignant est prévenu.

## 9. Exemples (tests de référence)

Question à plusieurs réponses A, B, C, D ; justes : A et C ; points de la question 2.

| Barème | Cochées | Points | Motif |
|---|---|---|---|
| (vide) | A, C | 4 | normal (4 cases bien traitées × `juste=1`) |
| `juste=2/CASES, faux=0` | A, B | 1 | normal (2 cases bien traitées) |
| `toutourien=2` | A, C | 2 | normal |
| `toutourien=2` | A | 0 | normal |
| `retrait=2` | A, B, D | 0 | borné (2 − 3 = −1, plancher 0) |
| `retrait=2, plancher=-1` | A, B, D | −1 | normal |
| `retrait=3, parerreur=0.5` | A | 2.5 | normal |
| `juste=1, faux=-1, plafond=2` | A, C | 2 | borné |
| `formule=BONNES-MAUVAISES` | A, B, C | 1 | normal |
| `formule=BONNES/ATTENDUES*POINTS` | A | 1 | normal |
| `toutourien=2, vide=0.5` | (aucune) | 0.5 | vide |
| `juste=1, decalage=-2, plancher=0` | A, B | 0 | normal (2 cases bien traitées, 2 − 2 = 0, le plancher ne change rien) |
| `formule=1/(BONNES-1)` | A | 0 | erreur (division par zéro) |

Question à réponse unique A, B, C ; juste : B.

| Barème | Barèmes de réponses | Cochées | Points | Motif |
|---|---|---|---|---|
| `juste=2, faux=-0.5` | — | B | 2 | normal |
| `juste=2, faux=-0.5` | — | A | −0.5 | normal |
| `juste=2, faux=-0.5, incoherent=-1` | — | A, B | −1 | incohérent |
| `juste=2` | C : `points=1` | C | 1 | normal |
| `toutourien=3` | — | B | 3 | normal |

Héritage (plusieurs réponses, A et C justes, points 2) :

| Niveaux | Barème effectif |
|---|---|
| `toutourien=2` ; `juste=1, faux=-1` | `juste=1, faux=-1` |
| `juste=2/CASES, faux=0` ; `retrait=3` | `juste=2/CASES, faux=0, retrait=3` (méthode « retrait » : `juste` et `faux` sont sans effet) |
| `retrait=2, plancher=-1` ; `vide=1` | `vide=1, retrait=2, plancher=-1` |
| `toutourien=2` ; `retrait=1, formule=1` | erreur : deux méthodes dans le même niveau |

Maximum : `juste=1, faux=-1` sur 4 cases → 4 ; `toutourien=2, max=3` → 3 ; question à plusieurs réponses sans réponse juste, `toutourien=2, vide=2` → 2.

## 10. Note finale

Réglages de l'épreuve (choix « réglée en détail ») :

| Réglage | Sens | Par défaut |
|---|---|---|
| Note maximale | La note d'une copie qui a tous les points ; 0 : la note est le total des points. | 20 |
| Grain | La note est un multiple du grain (à partir de la note d'une copie à 0 point). | 0.25 |
| Arrondi | Au plus proche, à l'inférieur ou au supérieur. | au plus proche |
| Plafond | La note ne dépasse pas la note maximale. | oui |
| Note minimale | La note ne descend pas en dessous ; vide : pas de minimum. | 0 |
| Note d'une copie à 0 point | Point de départ de l'échelle. | 0 |
| Total suffisant | Total de points qui donne la note maximale ; vide : le total du sujet. | vide |
| Questions sans réponse retirées | Nombre de questions laissées vides (motif **vide**) que l'on retire du calcul, en commençant par celles qui valent le plus. | 0 |

Calcul :

1. Total de référence `T` : la somme des maximums des questions gardées (après retrait des questions vides permises), ou le total suffisant s'il est donné.
2. Total de l'élève `t` : la somme des points des questions gardées.
3. Si `T ≤ 0` : la note est `t` arrondi à 2 décimales.
4. Avec une note maximale `M > 0` et une note de départ `N` : `x = (M − N) × t / T`, ramené au grain : `x = arrondi(x / grain) × grain + N`, l'arrondi suivant le réglage (au plus proche : demi vers le haut).
5. Sans note maximale (`M = 0`) : `x = arrondi(t / grain) × grain`.
6. Plafond (si activé et `M > 0`) : `x = min(x, M)`. Note minimale (si définie) : `x = max(x, minimale)`.
7. La note est arrondie à 4 décimales.

Les règles simples « sur 20 au quart de point », « sur 20 au demi-point » et « total des points » valent respectivement `M=20, grain 0.25`, `M=20, grain 0.5` et `M=0, grain 0.01`, avec les autres réglages par défaut.

Ce qui n'est pas repris : une note maximale inférieure à la note d'une copie à 0 point (échelle inversée).
