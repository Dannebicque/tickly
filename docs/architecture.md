# Architecture

## Vue d'ensemble

```
Navigateur ── Turbo / Stimulus ── Twig ─┐
          └─ îlots Vue (UX Vue) ────────┤
                                        ├── Symfony 7.4 LTS (FrankenPHP)
                                        │      ├── PostgreSQL
                                        │      ├── Messenger (à venir) ── worker Typst : génération des copies
                                        │      └── Messenger (à venir) ── worker Python/OpenCV : lecture des scans
```

## Décisions prises

| Sujet | Décision | Raison |
|---|---|---|
| Framework | Symfony 7.4 (LTS, support jusqu'en novembre 2028) | Stabilité pour un service hébergé |
| Pages | Twig + Turbo + Stimulus | Rendu serveur, accessible sans JavaScript, simple à maintenir |
| Interactions riches | Îlots Vue 3 via Symfony UX Vue | Éditeur, aperçu et vérification ont un état client riche |
| Build front | Vite + Symfony Reprise | UX Vue n'accepte les fichiers `.vue` qu'avec un bundler ; Reprise est l'héritier officiel d'Encore (rechargement à chaud, `entrypoints.json`, Stimulus). AssetMapper écarté : pas d'étape de build |
| PDF | Typst en version figée (`TYPST_VERSION` du `Dockerfile`) | Rapide, sans LaTeX, rendu reproductible |
| Dev | Docker Compose (FrankenPHP, Node, PostgreSQL) | Un seul `docker compose up` |
| Licence | AGPL-3.0-or-later + CLA | Open core : cœur libre, offre hébergée possible |

## Modèle de données

```
User ─1─n─ Exam ─1─n─ SubjectItem (ordonné par position)
                │        ├── Section     (titre)
                │        ├── SharedText  (titre, texte commun)
                │        └── Question ─1─n─ Answer (texte, juste ou non)
                ├── ExamSettings (intégré) : mélange, feuille réponse, gabarit, copies
                └── Scoring (intégré) : barème, d'après la logique d'AMC
```

- **Relationnel plutôt qu'un document JSON** : les questions et réponses ont une identité stable, nécessaire plus tard pour relier une case lue sur un scan à la réponse et pour garder les corrections quand le sujet change.
- **Héritage en une seule table** (`subject_item`, discriminant `kind` = `sec`, `grp`, `q`) : le sujet se lit d'une requête, dans l'ordre. Les codes reprennent le modèle JSON partagé avec l'éditeur Vue (`assets/vue/lib/subject.js`), qui reste le format d'échange entre le navigateur et le serveur.
- **Identifiant lisible** (`slug`) unique par enseignant : les adresses restent `/epreuves/{slug}/…`.
- Les listes d'élèves, copies et scans viendront avec leurs étapes.

## Comptes

Connexion par adresse e-mail et mot de passe (`form_login`, 12 caractères minimum, 5 essais par minute, « Rester connecté » 30 jours en option). Tout l'espace enseignant (`/epreuves`, `/eleves`, `/compte`) demande un compte ; connexion, inscription et design system sont publics. À venir : vérification de l'adresse et mot de passe oublié (envoi d'e-mails).

## Enregistrement du sujet

L'éditeur (îlot Vue) envoie le sujet entier en JSON (`PUT /epreuves/{slug}/sujet`, jeton CSRF dans l'en-tête `X-CSRF-Token`) une seconde après la dernière modification (`assets/vue/lib/autosave.js`). `App\Exam\SubjectMapper` valide la structure et remplace le sujet en base ; un refus renvoie un message lisible, affiché dans l'éditeur avec un bouton Réessayer. À revoir quand les copies seront imprimées : un sujet imprimé ne devra plus être remplacé en entier.

## Formats de sujet

`src/Format/` lit les sujets écrits ailleurs et produit le modèle JSON de l'éditeur, ensuite validé par `SubjectMapper` :

- **Texte Tickly** (`TicklyText`) : même grammaire que `assets/vue/lib/textFormat.js`, en lecture et en écriture (téléchargement `sujet.txt`). Toute évolution de la syntaxe se fait des deux côtés, avec les tests correspondants.
- **AMC-TXT** (`AmcTxtImporter`) : groupes, questions simples, multiples et ouvertes, points `b`, `haut` ou `MAX`. Barèmes détaillés et images non repris.
- **GIFT** (`GiftImporter`) : catégories, choix unique, multiple pondéré, vrai ou faux, développement. Réponses courtes, numériques et d'association reprises en réponse rédigée.

Chaque import renvoie des remarques en français sur ce qui n'a pas été repris tel quel ; elles s'affichent après l'import. `SubjectFormat::detect()` devine le format quand l'enseignant ne le précise pas.

## Données d'exemple

Création, titre, date, questions, mise en page et barème sont enregistrés. Les étapes Impression à Notes lisent encore `src/Demo/DemoData.php` et l'annoncent à l'écran. `make db` crée le compte de démonstration et y charge quatre épreuves d'exemple (`app:demo:charger`).

## Séparation open core

Le dépôt `tickly` est le **cœur**, sous AGPL-3.0 : tout ce qu'il faut pour créer, imprimer et corriger des épreuves, auto-hébergeable.

Les fonctions propres à l'offre hébergée vivront dans un **bundle Symfony séparé** (dépôt privé, par exemple `tickly/saas-bundle`), installé seulement sur l'instance hébergée :

- facturation et abonnements, quotas de l'offre gratuite ;
- comptes établissement, connexion ENT ;
- supervision propre à l'hébergement.

Règles :

1. Le cœur ne dépend jamais du bundle SaaS. Le bundle s'appuie sur des **points d'extension** du cœur : interfaces (par exemple `QuotaCheckerInterface` avec une implémentation « illimitée » par défaut), évènements Symfony, emplacements Twig (`{% block %}` ou composants surchargeables).
2. Les écrans du cœur restent complets sans le bundle (en auto-hébergement, pas de quota ni de paiement).
3. Le CLA permet d'utiliser les contributions dans les deux.

Les maquettes affichent déjà le quota (barre du haut, écran Compte) : ces éléments deviendront des points d'extension.

## Questions ouvertes

- Feuille réponse séparée par défaut ou réponses dans le sujet.
- Longueur de l'identifiant élève par établissement (8 chiffres dans les maquettes).
- Hébergeur (France) et stratégie de stockage des scans.
- Pilotes d'import/export (Pronote, Apogée, Moodle) après la v1.
