# Tickly

> Créer, imprimer et corriger des QCM papier depuis le navigateur.
> Une alternative web, moderne et accessible à [Auto Multiple Choice](https://www.auto-multiple-choice.net/).

**État : premières fonctions réelles.** Comptes, épreuves, éditeur de questions (enregistrement automatique, import AMC-TXT et GIFT, export texte), mise en page et barème sont enregistrés en base, et les copies PDF se génèrent (Typst, questions et réponses mélangées par copie, QR code par page). Les scans déposés sont lus en tâche de fond (Python + OpenCV) et les cases douteuses se tranchent à l'écran de vérification. Les listes d'élèves s'importent (CSV ou cellules collées) ; chaque copie est rapprochée d'un élève par le numéro coché, avec le nom écrit en extrait pour contrôler et régler les cas douteux. Les notes se calculent d'après le barème (logique d'Auto Multiple Choice) et s’exportent en CSV, avec la copie annotée de chaque élève en PDF. Tickly est un nom de travail.

## Vision

Un enseignant de lycée ou du supérieur écrit son sujet, imprime des copies personnalisées, scanne les copies remplies et récupère les notes, sans installer de logiciel ni apprendre LaTeX.

- **Une seule ligne de sept étapes** pour chaque épreuve : Questions, Mise en page et barème, Impression, Scans, Vérification, Identification, Notes. Les étapes ne bloquent jamais : l'interface signale ce qui manque.
- **Trois façons d'écrire les questions** sur un même modèle, convertibles entre elles : formulaire guidé, format texte maison, LaTeX compatible AMC.
- **Un assistant IA pour préparer les questions**, si vous le souhaitez : Claude, ChatGPT ou Le Chat propose, vous relisez avant d'ajouter ([docs/assistants-ia.md](docs/assistants-ia.md)).
- **La copie papier** porte des repères ArUco aux coins, un QR code par page et une grille d'identifiant élève : l'ordre d'impression et de scan n'a pas d'importance.
- **L'humain tranche les cas douteux** (vérification des cases, identification des copies) avec une interface pensée pour le clavier et la tablette.
- **Accessibilité** visée : RGAA 4.1 / WCAG 2.2 niveau AA pour l'interface enseignant.
- **Open core** : le cœur est libre (AGPL-3.0) et auto-hébergeable ; une offre hébergée (SaaS) finance le projet.

## Démarrer

Prérequis : Docker avec Docker Compose v2, et `make`.

```bash
git clone https://github.com/Dannebicque/tickly.git
cd tickly
make install
```

`make install` crée `.env.local`, construit l'image, démarre les conteneurs, installe les dépendances PHP et JS et prépare la base avec un compte de démonstration rempli d'épreuves d'exemple : `demo@tickly.test`, mot de passe `demonstration-tickly` (développement seulement). Ouvrez ensuite <http://localhost:6600>. Le serveur Vite démarre en une minute environ au premier lancement (`make vite` pour le suivre) ; les pages chargent leurs scripts depuis <http://localhost:6601>.

| Service    | Rôle                                                          |
|------------|---------------------------------------------------------------|
| `php`      | FrankenPHP (Caddy + PHP 8.4, Alpine) et Typst en version figée |
| `node`     | Serveur Vite (Symfony Reprise) avec rechargement à chaud, port 6601 |
| `database` | PostgreSQL 17, port 6602 sur la machine (comptes, épreuves ; base `tickly_test` recréée à chaque lancement des tests) |
| `worker`   | Tâches de fond : génération des copies et du corrigé, lecture et tri des scans, conservation des scans chaque nuit (Messenger + Scheduler) |
| `scanner`  | Lecteur des scans (Python, OpenCV), service interne |
| `mailpit`  | Reçoit les e-mails envoyés en développement, port 6603 |

## Mise en ligne

Serveur Docker avec Traefik, base PostgreSQL commune, sauvegardes : voir [docs/deploiement.md](docs/deploiement.md) et les fichiers de [`deploy/`](deploy/).

## Développement

`make` liste toutes les commandes, rangées par thème. Les plus courantes :

| Commande          | Effet                                                              |
|-------------------|--------------------------------------------------------------------|
| `make up` / `make down` | Démarre / arrête la stack                                    |
| `make logs`, `make vite` | Journaux de tous les conteneurs, du serveur Vite            |
| `make logs-scans`        | Journaux de la lecture des scans (worker, service Python)   |
| `make worker-restart`    | Relance la lecture des scans après un changement de code    |
| `make sh`         | Shell dans le conteneur PHP                                        |
| `make console c="debug:router"` | Console Symfony (idem `make composer c=…`, `make npm c=…`) |
| `make test`       | Tests PHPUnit et JS (`make test-php c="--filter=PagesTest"` pour un seul) |
| `make qa`         | Ce que vérifie la CI : style, lint Symfony, PHPStan, tests          |
| `make cs-fix`     | Corrige le style PHP et Twig                                       |
| `make a11y`       | Audit axe-core (clair et sombre) et tests au clavier, stack lancée |
| `make copie`      | Génère `var/copie-exemple.pdf` avec Typst                          |
| `make ci`         | `qa` + `a11y` + `copie` : tout avant d'ouvrir une pull request     |
| `make assets`     | Compile les assets dans `public/build` (arrête le serveur Vite)    |
| `make build`      | Reconstruit les images de zéro (`--pull --no-cache`)               |
| `make doctor`     | Diagnostique Docker, l'horloge, le disque, le réseau et les ports  |

**Ports par défaut** : 6600 (application), 6601 (Vite), 6602 (PostgreSQL, pour un client SQL : utilisateur, mot de passe et base `tickly`), 6603 (Mailpit, les e-mails de développement).

**Réglages locaux** : `.env.local` (copié depuis [`.env.local.dist`](.env.local.dist), non versionné) change les ports, Xdebug ou la base. Le Makefile le passe à Docker Compose.

**Accessibilité** : la passe au lecteur d'écran se fait à la main, avec [cette grille](docs/verification-lecteur-ecran.md). `make a11y` lance Playwright dans un conteneur (`mcr.microsoft.com/playwright`, même version que le paquet npm) en réseau `host`. Sous Docker Desktop (macOS, Windows), activez *Settings › Resources › Network › Enable host networking*, ou utilisez `make a11y-host` avec Node et Playwright installés sur la machine (`npx playwright install chromium`).

**Sans Docker** : PHP 8.4, Composer, Node 22, PostgreSQL et le [binaire Typst 0.15.1](https://github.com/typst/typst/releases/tag/v0.15.1). Ajoutez `NO_DOCKER=1` aux commandes : `make vendor node_modules NO_DOCKER=1`, `make qa NO_DOCKER=1`. Lancez le serveur avec `symfony serve` (ou `php -S 127.0.0.1:6600 -t public`) et `npm run dev`.

## Dépannage

Commencez par `make doctor` : il vérifie Docker, l'horloge, le disque, l'accès aux dépôts et les ports, et propose un remède pour chaque point.

**Le disque de Docker est plein.** Symptômes : `make up` échoue avec « dependency database failed to start », et `docker compose logs database` montre « No space left on device » ; ou bien le build échoue sur « At least one invalid signature was encountered ». `make doctor` affiche l'espace libre. Remède :

```bash
docker system df            # ce qui occupe la place
docker builder prune -af    # cache de build
docker image prune -af      # images non utilisées
docker volume prune         # volumes orphelins : lisez la liste avant de confirmer
make reset && make up
```

`docker volume prune` supprime aussi les volumes d'autres projets dont les conteneurs sont arrêtés (leurs bases de données comprises). Si la place manque toujours, agrandissez le disque virtuel : Docker Desktop › *Settings › Resources › Advanced › Virtual disk limit*.

**La base ne démarre pas pour une autre raison** : `docker compose logs database` donne la cause. `make reset` supprime les conteneurs et le volume de la base (vide pour l'instant), puis `make up` repart de zéro.

**« At least one invalid signature was encountered » pendant un build** (apt, dans une image Debian). L'image PHP de Tickly est sur Alpine et n'utilise plus apt, mais l'erreur peut revenir avec d'autres images. Causes possibles :

1. **Le disque de Docker est plein** : voir ci-dessus.
2. **Docker Desktop trop ancien** (Engine avant 25, soit avant 2024) : son filtre seccomp ne connaît pas des appels système récents, gpgv échoue et apt l'annonce comme une signature invalide. Si `docker run --rm --security-opt seccomp=unconfined debian:bookworm-slim apt-get update` passe alors que la même commande sans l'option échoue, c'est cela : mettez Docker Desktop à jour.
3. **L'horloge est décalée** (machine ou machine virtuelle de Docker) : activez le réglage automatique de la date et de l'heure, redémarrez Docker Desktop, puis `make build`. Attention : les conteneurs affichent l'heure UTC, une heure d'écart avec Paris en hiver (deux en été) est normale. `make doctor` compare les horloges en UTC.

**« port is already allocated » ou « address already in use »** : un autre programme occupe 6600, 6601, 6602 ou 6603. `make doctor` dit lequel ; changez `HTTP_PORT`, `VITE_PORT`, `DB_PORT` ou `MAILPIT_PORT` dans `.env.local`, puis `make restart`.

**La page s'affiche sans style ni script** : le serveur Vite n'est pas prêt. `make vite` montre son avancement ; au premier démarrage il attend `vendor/` puis installe les paquets npm.

**Les tests fonctionnels échouent sur `entrypoints.json`** : ils lisent `public/build/`. `make test-php` lance `make assets` s'il manque ; relancez `make up` ensuite pour retrouver le rechargement à chaud.

**Mac Apple Silicon** : l'image télécharge le Typst ARM64 ; si une ancienne image x86 traîne, `make build`.

## Identité visuelle

Logo « Repères », couleur encre violette, polices Figtree et Libertinus Serif : voir la [charte graphique](docs/charte-graphique.md). Fichiers du logo dans [`docs/brand/logo/`](docs/brand/logo/).

## Écrans

| URL                                   | Écran                        | Technique                    |
|---------------------------------------|------------------------------|------------------------------|
| `/epreuves`                           | Mes épreuves                 | Twig                         |
| `/epreuves/nouvelle`                  | Nouvelle épreuve             | Twig, validation serveur     |
| `/epreuves/{id}/questions`            | 1. Questions                 | îlot Vue `QuestionEditor`    |
| `/epreuves/{id}/mise-en-page`         | 2. Mise en page et barème    | Twig + îlot `PaperPreview`   |
| `/epreuves/{id}/impression`           | 3. Impression                | Twig, copies PDF Typst       |
| `/epreuves/{id}/scans`                | 4. Scans                     | Twig + Stimulus              |
| `/epreuves/{id}/verification`         | 5. Vérification              | îlot Vue `VerificationQueue` |
| `/epreuves/{id}/identification`       | 6. Identification            | Twig + Stimulus + Turbo Frame|
| `/epreuves/{id}/notes`                | 7. Notes                     | Twig, export CSV             |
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
  Controller/        un contrôleur par zone (épreuves, élèves, compte, connexion, design system)
  Entity/            modèle Doctrine : User, Exam, SubjectItem (Section, SharedText, Question), Answer
  Exam/              étapes (ExamStep), types et réglages (QuestionType, barème…), ExamSlugger
  Form/              formulaires Symfony (thème accessible : templates/form/)
  Format/            lecture et écriture des sujets : texte Tickly, AMC-TXT, GIFT
  Demo/              données d'exemple (étapes pas encore branchées, compte de démonstration)
  Scan/, Deposit/    dépôt et lecture des scans (par épreuve, ou depuis l'accueil avec tri par QR code)
  Typst/             rendu PDF via le binaire Typst
templates/
  components/        composants Twig (Alert, Badge, Stepper, PageHead…)
  exam/step/         un gabarit par étape
  typst/copie.typ    la copie imprimée validée
tests/
  Controller/, Unit/, Integration/  PHPUnit (Integration : base PostgreSQL réelle)
  a11y/audit.mjs     audit axe-core (WCAG 2.2 AA) de tous les écrans, clair et sombre
  a11y/clavier.mjs   parcours au clavier de tous les écrans et scénarios de focus
docs/                architecture, choix techniques
```

## Choix techniques

- **Symfony 7.4 LTS**, Twig, Turbo et Stimulus pour les pages ; **îlots Vue 3** (Symfony UX Vue) là où l'interaction est riche : éditeur de questions, aperçu de la copie, file de vérification.
- **Vite via [Symfony Reprise](https://github.com/symfony/reprise)** (l'héritier de Webpack Encore) pour compiler les composants Vue monofichiers et servir le rechargement à chaud. AssetMapper est écarté : il n'a pas d'étape de build, donc pas de fichiers `.vue`.
- **Typst en version figée** (0.15.1, dans le `Dockerfile`) pour générer les copies : rendu rapide, reproductible d'une génération à l'autre.
- Polices auto-hébergées (Fontsource), formules avec KaTeX (MathML inclus).
- Détails et décisions à venir : [docs/architecture.md](docs/architecture.md).

## Qualité

| Outil                    | Commande        |
|--------------------------|-----------------|
| PHP CS Fixer (@Symfony)  | `make cs` (`make cs-fix` pour corriger) |
| Twig CS Fixer            | `make cs`       |
| Lint Twig, YAML, conteneur | `make lint`   |
| PHPStan niveau 6         | `make stan`     |
| PHPUnit                  | `make test-php` |
| Tests JS (node:test)     | `make test-js`  |
| axe-core et tests au clavier (Playwright) | `make a11y` |

`make qa` enchaîne style, lint, PHPStan et tests ; `make ci` ajoute l'audit d'accessibilité et la copie Typst. La CI GitHub Actions lance tout cela à chaque pull request, construit l'image Docker et compile la copie Typst.

## Contribuer

Les contributions sont les bienvenues : lisez [CONTRIBUTING.md](CONTRIBUTING.md). Toute contribution de code demande d'accepter le [CLA](CLA.md), qui permet de maintenir l'offre hébergée à côté du cœur libre.

## Licence

[GNU Affero General Public License v3.0 ou ultérieure](LICENSE). Si vous proposez Tickly modifié en service en ligne, vous devez publier vos modifications.
