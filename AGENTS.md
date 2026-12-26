# Consignes pour les agents (IA et outils automatiques)

Ce fichier s'adresse aux agents de code (Claude Code, Codex, Copilot…) qui travaillent sur Tickly. Il complète [CONTRIBUTING.md](CONTRIBUTING.md), qui reste la règle pour tous les contributeurs.

## Le projet en bref

Tickly crée, imprime et corrige des QCM papier depuis le navigateur (alternative web à Auto Multiple Choice), pour les enseignants de lycée et du supérieur. Open core : ce dépôt est le cœur sous AGPL-3.0.

- Symfony 7.4 LTS, PHP 8.4 (FrankenPHP), Twig + Turbo + Stimulus, îlots Vue 3 via Symfony UX Vue, build Vite via Symfony Reprise.
- PDF des copies : Typst en version figée (`Dockerfile`), gabarit `templates/typst/epreuve.typ` (données de `App\Print\CopyBuilder`) ; `copie.typ` reste la maquette validée.
- État : comptes, épreuves, sujet, mise en page, barème, génération des copies, dépôt/lecture des scans (par épreuve ou depuis l'accueil), vérification, listes d'élèves, identification, notes et copies annotées réels, administration de l'instance avec tableau de bord d'usage, santé du service et suppression RGPD, assistants IA (serveur MCP : sujets lus, questions proposées puis relues, voir [docs/assistants-ia.md](docs/assistants-ia.md)) (`src/Entity/`, `src/Print/`, `src/Scan/`, `src/Deposit/`, `src/Roster/`, `src/Identification/`, `src/Grading/`, `src/Admin/`, `src/Usage/`, `src/Assistant/`, `scanner/`). `src/Demo/` ne sert plus qu'au compte de démonstration et au design system.
- Tâches de fond : Symfony Messenger (transport Doctrine : génération des copies et du corrigé, lecture des scans) et Scheduler (chaque nuit : conservation des scans, rappels d'échéance des accès offerts, journal d'usage rendu anonyme après 24 mois, archives de données effacées après 7 jours, accès d'assistants expirés ; `src/Retention/RetentionSchedule.php`), conteneurs `worker` et `scanner` dans `compose.yaml`. E-mails : Symfony Mailer, Mailpit en développement. Après un changement de code PHP lu par le worker : `make worker-restart`.
- Architecture et décisions : [docs/architecture.md](docs/architecture.md).

## Langue

- Interface, documentation, commentaires, messages de commit, issues et PR : **en français**.
- Noms de classes, méthodes et variables : en anglais.
- Commits à l'impératif, un sujet par commit (« Ajouter… », « Corriger… »).

## Commandes

Le `Makefile` est le point d'entrée : `make` liste les cibles. Réutilisez-les plutôt que de recopier les commandes, et ajoutez-y toute nouvelle tâche courante (avec un `## commentaire` pour `make help`).

```bash
make install        # première mise en route (image, conteneurs, dépendances, base)
make db             # migrations + compte demo@tickly.test / demonstration-tickly (super-admin), rempli d'épreuves d'exemple, et collegue@tickly.test vide
make up / make down # stack complète, http://localhost:6600 (Vite 6601, Postgres 6602, Mailpit 6603)
make qa             # style PHP/Twig, lint Symfony, PHPStan, PHPUnit, tests JS (comme la CI)
make test-js        # tests JS (node --test, pas vitest)
make assets         # build Vite
make a11y           # audit axe-core clair + sombre, puis tests au clavier (stack lancée)
make a11y-clavier   # tests au clavier seuls ; c="onglets" pour n'en lancer que quelques-uns
make copie          # var/copie-exemple.pdf avec Typst
make ci             # qa + a11y + copie
make audit          # failles connues dans les dépendances (contrôle quotidien en CI : dependances.yaml)
make doctor         # diagnostic Docker, horloge, disque, réseau, ports
```

Sans Docker (PHP 8.4, Node 22, Typst sur la machine) : ajoutez `NO_DOCKER=1`, par exemple `make qa NO_DOCKER=1`.

La CI (`.github/workflows/ci.yaml`) lance tout cela, a11y comprise : une PR doit être verte. Si vous changez une étape de la CI, mettez à jour la cible correspondante du Makefile, et inversement.

## Interface : règles non négociables

**Charte graphique : [docs/charte-graphique.md](docs/charte-graphique.md).** À lire avant toute modification visible.

- **Couleurs** : uniquement les jetons de `assets/styles/tokens.css` (`var(--color-…)`). Aucune valeur hexadécimale en dur dans les templates, le CSS des composants ou les îlots Vue. Exceptions tolérées : le papier simulé (`--paper-*` et `paper.css`) et les SVG de scan factices.
- **Couleur de marque** : encre violette (`--color-accent`, `#5b2fc9` / `#b9a3ff`). Elle sert aux actions et à la marque, jamais aux états. États : `--color-ok` (juste), `--color-warn` (à vérifier), `--color-err` (erreur).
- **Surligneur** `--color-highlight` (`#ffd166`) : jamais en texte ni en trait fin sur fond clair (1,44:1).
- **Logo** : utiliser `<twig:Logo />` (symbole, couleurs par `--logo-frame` / `--logo-tick`) suivi du mot en texte réel, ou les fichiers de `docs/brand/logo/`. Ne jamais redessiner, recolorer ni déformer le logo. Le favicon est `public/favicon.svg`.
- **Polices** : Figtree (interface), Libertinus Serif (énoncés de copie), servies par Fontsource. N'ajoutez pas de police ni d'appel à Google Fonts ou à un CDN.
- **Accessibilité** : RGAA 4.1 / WCAG 2.2 AA. Texte ≥ 4,5:1, bordures, icônes et focus ≥ 3:1, en clair **et** en sombre. Un seul `h1` par écran, focus visible, tout au clavier, cibles ≥ 44 px (`--target-min`), libellé visible sur chaque champ, jamais d'information par la seule couleur. Toute nouvelle couleur s'accompagne de ses ratios dans la charte.
- **Mode sombre** : chaque jeton a sa valeur `light-dark()`. Vérifiez les deux thèmes. La copie (papier) reste blanche en sombre.
- **Composants** : réutilisez ceux de `templates/components/` et `/design-system` avant d'en créer un. Un nouveau composant apparaît sur `/design-system`.
- **Ton** : vouvoiement, phrases courtes, vocabulaire d'enseignant (copie, épreuve, barème, élève). Jamais « OMR », « parsing », « batch » ni « compilation » dans l'interface. Exemples dans la charte, § 4.

## Code

- PHP : `declare(strict_types=1)`, classes `final` par défaut, style @Symfony, PHPStan niveau 6 sans erreur.
- Twig par défaut ; îlot Vue seulement pour un état client riche (éditeur, aperçu, vérification), données passées par props.
- Tout nouvel écran : ajouté à `tests/Controller/PagesTest.php` et à `tests/a11y/pages.mjs` (audit axe-core et parcours au clavier). Une interaction qui déplace ou retire des éléments : un scénario dans `tests/a11y/clavier.mjs`, le focus ne doit jamais être perdu. Toute logique JS pure : un test `*.test.js`.
- Typst : ne changez pas la version sans valider à nouveau le rendu de la copie. Les repères ArUco et le QR de la copie ne se touchent pas sans test de lecture (`scanner/tests`, `make test-scanner`). Le format du QR est partagé par `App\Print\PageCode` et `scanner/tickly_scanner/pagecode.py` : changez les deux ensemble.
- E-mails : `App\Mail\TicklyEmail` (transactionnel ou information), gabarits `templates/email/<nom>.html.twig` et `.txt.twig` qui étendent `email/base.*`, ajoutés à `App\Mail\MailPreviews` (prévisualisation `/dev/e-mails`, tests). Voir [docs/e-mails.md](docs/e-mails.md).
- Assistants IA : jamais de donnée d'élève dans un outil, aucune question ajoutée à un sujet sans relecture de l'enseignant.
- Open core : pas de dépendance du cœur vers les modules de l'offre hébergée (facturation, quotas, comptes établissement).

## Pièges connus

- Les tests PHPUnit recréent la base `<base>_test` à chaque lancement (`tests/bootstrap.php`) : PostgreSQL doit être joignable. `TICKLY_KEEP_TEST_DB=1` garde la base existante.
- Formulaires : Symfony Form avec le thème `templates/form/tickly_theme.html.twig` et le récapitulatif `templates/form/_error_summary.html.twig`. Messages de validation écrits en français dans les contraintes (pas de traducteur).
- `.npmrc` contient `install-links=true` : nécessaire pour les paquets `@symfony/ux-*` livrés par Composer (`file:vendor/…`). Lancez `composer install` avant `npm ci`.
- PHP 8.4 est requis (Symfony Reprise). En local avec une version inférieure, n'ajoutez pas de contournement au dépôt.
- Un `composer remove` d'un bundle avec recette Flex peut supprimer `package.json` : vérifiez le diff.

## Ce qu'un agent ne fait pas sans accord explicite

- Changer la charte (couleurs, logo, polices) : elle est validée ; proposez, ne modifiez pas.
- Modifier `LICENSE`, `CLA.md` ou la séparation open core.
- Pousser sur `main` : passez par une branche et une PR.
