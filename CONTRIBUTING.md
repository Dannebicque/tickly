# Contribuer à Tickly

Merci de votre intérêt ! Tickly est développé en français : issues, pull requests et commentaires de code s'écrivent en français. Les noms de classes, de méthodes et de variables restent en anglais.

## Avant de commencer

- Pour un changement important, ouvrez d'abord une issue pour en discuter.
- Toute contribution de code demande d'accepter le [CLA](CLA.md) (voir plus bas).
- Soyez bienveillant : les retours portent sur le code, pas sur les personnes.

## Mettre en place l'environnement

```bash
make install   # première fois
make qa        # avant chaque commit
```

`make` liste toutes les commandes ; `make doctor` aide quand Docker coince.

Voir le [README](README.md) pour l'installation sans Docker.

## Règles du projet

### Interface et accessibilité

L'accessibilité n'est pas une option : visez **RGAA 4.1 / WCAG 2.2 AA**.

- Utilisez les composants du design system (`/design-system`, `templates/components/`, `assets/styles/`) avant d'en créer un nouveau. Pas de couleur en dur : passez par les jetons de `assets/styles/tokens.css`.
- Chaque écran : un seul `h1`, un `<title>` unique, un focus visible, tout utilisable au clavier.
- Chaque champ a un libellé visible ; aides et erreurs sont liées par `aria-describedby`.
- Jamais d'information portée par la seule couleur ; chaque graphique a une alternative textuelle.
- Vérifiez en thème clair **et** sombre, puis lancez `npm run a11y` et `npm run a11y:clavier`. Pour un changement important, suivez aussi la [grille de vérification au lecteur d'écran](docs/verification-lecteur-ecran.md).
- Vocabulaire d'enseignant : copie, case, barème. Pas de « compilation », « OMR » ni « parsing » dans l'interface.

### Twig, Stimulus ou Vue ?

- Par défaut : **Twig** rendu côté serveur, **Turbo** pour la navigation, **Stimulus** pour les petites interactions.
- **Îlot Vue** seulement quand l'état côté client est riche (éditeur, aperçu en direct, file de vérification). Un îlot reçoit ses données par props depuis Twig (`vue_component()`).

### Code

- PHP : `declare(strict_types=1)`, classes `final` par défaut, style @Symfony (`make cs-fix`), PHPStan sans erreur.
- Tests : tout nouvel écran est ajouté à `tests/Controller/PagesTest.php` et à `tests/a11y/pages.mjs` ; toute logique JS pure a son test `*.test.js`.
- Typst : la version est figée dans le `Dockerfile`. La changer demande de valider à nouveau le rendu de la copie.

### Open core

Le cœur (ce dépôt) est sous AGPL-3.0. Les fonctions propres à l'offre hébergée (facturation, quotas, comptes établissement) vivent dans des modules séparés : voir [docs/architecture.md](docs/architecture.md). Ne mettez pas de dépendance du cœur vers ces modules.

## Pull requests

1. Créez une branche depuis `main`.
2. Des commits lisibles, un sujet par commit, message à l'impératif (« Ajouter… », « Corriger… »).
3. `make ci` passe (style, lint, PHPStan, tests, accessibilité, copie).
4. Décrivez le changement, avec une capture d'écran pour toute modification visible.
5. Indiquez dans la description : « J'accepte le CLA de Tickly (CLA.md) ».

## Le CLA, pourquoi ?

Tickly est en open core : le cœur reste libre, et le mainteneur propose aussi une version hébergée qui finance le projet. Le [CLA](CLA.md) vous laisse propriétaire de votre contribution mais accorde au mainteneur une licence lui permettant de la distribuer aussi sous d'autres conditions. Sans lui, l'offre hébergée ne pourrait pas intégrer les contributions.
