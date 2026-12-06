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

## Maquettes et données factices

`src/Demo/DemoData.php` fournit toutes les données des écrans. Le modèle du sujet (sections, textes communs, questions) est le même côté PHP et côté Vue (`assets/vue/lib/subject.js`) : c'est le futur format JSON stocké en base. Rien n'est enregistré pour l'instant.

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
