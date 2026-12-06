# Tickly

> Créer, imprimer et corriger des QCM papier depuis le navigateur.
> Une alternative web, moderne et accessible à [Auto Multiple Choice](https://www.auto-multiple-choice.net/).

**État : maquettes navigables.** Les écrans existent avec des données factices ; la logique métier (génération des copies, lecture des scans, notes) reste à écrire. Tickly est un nom de travail.

## Vision

Un enseignant de lycée ou du supérieur écrit son sujet, imprime des copies personnalisées, scanne les copies remplies et récupère les notes, sans installer de logiciel ni apprendre LaTeX.

- **Une seule ligne de sept étapes** pour chaque épreuve : Questions, Mise en page et barème, Impression, Scans, Vérification, Identification, Notes. Les étapes ne bloquent jamais : l'interface signale ce qui manque.
- **Trois façons d'écrire les questions** sur un même modèle, convertibles entre elles : formulaire guidé, format texte maison, LaTeX compatible AMC.
- **La copie papier** porte des repères ArUco aux coins, un QR code par page et une grille d'identifiant élève : l'ordre d'impression et de scan n'a pas d'importance.
- **L'humain tranche les cas douteux** (vérification des cases, identification des copies) avec une interface pensée pour le clavier et la tablette.
- **Accessibilité** visée : RGAA 4.1 / WCAG 2.2 niveau AA pour l'interface enseignant.
- **Open core** : le cœur est libre (AGPL-3.0) et auto-hébergeable ; une offre hébergée (SaaS) finance le projet.

## Démarrer

Prérequis : Docker avec Docker Compose v2.

```bash
git clone https://github.com/Dannebicque/tickly.git
cd tickly
docker compose up -d --build --wait
```

Puis ouvrez <http://localhost:8000>. Au premier démarrage, le conteneur `php` installe les dépendances Composer, puis le conteneur `node` installe les paquets npm et lance le serveur Vite (une à deux minutes). Les pages chargent leurs scripts depuis <http://localhost:5173>.

| Service    | Rôle                                                          |
|------------|---------------------------------------------------------------|
| `php`      | FrankenPHP (Caddy + PHP 8.4) et Typst en version figée        |
| `node`     | Serveur Vite (Symfony Reprise) avec rechargement à chaud, port 5173 |
| `database` | PostgreSQL 17 (prêt, pas encore utilisé par les maquettes)    |

Commandes utiles (voir `make help`) :

```bash
make qa        # style, analyse statique, tests PHP et JS
make copie     # génère var/copie-exemple.pdf avec Typst
make sh        # shell dans le conteneur PHP
```

Sans Docker : PHP 8.4, Composer, Node 22 et le [binaire Typst 0.15.1](https://github.com/typst/typst/releases/tag/v0.15.1), puis `composer install`, `npm ci`, `npm run build` (ou `npm run dev` pour le rechargement à chaud) et `symfony serve` (ou `php -S 127.0.0.1:8000 -t public`).

## Identité visuelle

Logo « Repères », couleur encre violette, polices Figtree et Libertinus Serif : voir la [charte graphique](docs/charte-graphique.md). Fichiers du logo dans [`docs/brand/logo/`](docs/brand/logo/).

## Écrans

| URL                                   | Écran                        | Technique                    |
|---------------------------------------|------------------------------|------------------------------|
| `/epreuves`                           | Mes épreuves                 | Twig                         |
| `/epreuves/nouvelle`                  | Nouvelle épreuve             | Twig, validation serveur     |
| `/epreuves/{id}/questions`            | 1. Questions                 | îlot Vue `QuestionEditor`    |
| `/epreuves/{id}/mise-en-page`         | 2. Mise en page et barème    | Twig + îlot `PaperPreview`   |
| `/epreuves/{id}/impression`           | 3. Impression                | Twig, PDF Typst d'exemple    |
| `/epreuves/{id}/scans`                | 4. Scans                     | Twig + Stimulus              |
| `/epreuves/{id}/verification`         | 5. Vérification              | îlot Vue `VerificationQueue` |
| `/epreuves/{id}/identification`       | 6. Identification            | Twig + Stimulus + Turbo Frame|
| `/epreuves/{id}/notes`                | 7. Notes                     | Twig + îlot `PaperPreview`   |
| `/eleves`, `/compte`                  | Listes d'élèves, compte      | Twig                         |
| `/design-system`                      | Catalogue des composants     | Twig                         |

Épreuves d'exemple : `derivation` (à l'étape Vérification), `r101`, `thermo` (brouillon), `guerre-froide` (terminée).

## Structure

```
assets/
  styles/            design system : tokens.css, base, layout, components/, screens/
  controllers/       contrôleurs Stimulus (thème, dépôt de scans, filtres…)
  vue/controllers/   îlots Vue montés par {{ vue_component() }}
  vue/components/    composants internes aux îlots
  vue/lib/           modèle du sujet, formats texte et LaTeX (testés avec node:test)
src/
  Controller/        un contrôleur par zone (épreuves, élèves, compte, design system)
  Exam/              Exam, ExamStep (les 7 étapes)
  Demo/DemoData.php  données factices des maquettes (à remplacer)
  Typst/             rendu PDF via le binaire Typst
templates/
  components/        composants Twig (Alert, Badge, Stepper, PageHead…)
  exam/step/         un gabarit par étape
  typst/copie.typ    la copie imprimée validée
tests/
  Controller/, Unit/ PHPUnit
  a11y/audit.mjs     audit axe-core (WCAG 2.2 AA) de tous les écrans, clair et sombre
docs/                architecture, choix techniques
```

## Choix techniques

- **Symfony 7.4 LTS**, Twig, Turbo et Stimulus pour les pages ; **îlots Vue 3** (Symfony UX Vue) là où l'interaction est riche : éditeur de questions, aperçu de la copie, file de vérification.
- **Vite via [Symfony Reprise](https://github.com/symfony/reprise)** (l'héritier de Webpack Encore) pour compiler les composants Vue monofichiers et servir le rechargement à chaud. AssetMapper est écarté : il n'a pas d'étape de build, donc pas de fichiers `.vue`.
- **Typst en version figée** (0.15.1, dans le `Dockerfile`) pour générer les copies : rendu rapide, reproductible d'une génération à l'autre.
- Polices auto-hébergées (Fontsource), formules avec KaTeX (MathML inclus).
- Détails et décisions à venir : [docs/architecture.md](docs/architecture.md).

## Qualité

| Outil                    | Commande                                   |
|--------------------------|--------------------------------------------|
| PHP CS Fixer (@Symfony)  | `vendor/bin/php-cs-fixer check`            |
| Twig CS Fixer            | `vendor/bin/twig-cs-fixer lint`            |
| PHPStan niveau 6         | `vendor/bin/phpstan analyse`               |
| PHPUnit                  | `bin/phpunit`                              |
| Tests JS (node:test)     | `npm test`                                 |
| axe-core + Playwright    | `BASE_URL=http://localhost:8000 npm run a11y` |

La CI GitHub Actions lance tout cela à chaque pull request, construit l'image Docker et compile la copie Typst.

## Contribuer

Les contributions sont les bienvenues : lisez [CONTRIBUTING.md](CONTRIBUTING.md). Toute contribution de code demande d'accepter le [CLA](CLA.md), qui permet de maintenir l'offre hébergée à côté du cœur libre.

## Licence

[GNU Affero General Public License v3.0 ou ultérieure](LICENSE). Si vous proposez Tickly modifié en service en ligne, vous devez publier vos modifications.
