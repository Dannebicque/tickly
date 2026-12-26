# Vérifier Tickly au lecteur d'écran

Les tests automatiques couvrent les règles axe-core (`make a11y`) et le clavier : tout est atteint, le focus se voit et n'est jamais perdu (`make a11y-clavier`). Ils ne disent pas ce qu'on **entend**. Cette grille le vérifie, en 30 à 40 minutes par lecteur d'écran.

**État : grille écrite le 22 décembre 2026, passe NVDA et passe VoiceOver à faire.**

## Préparer

`make up`, `make db`, puis le compte `demo@tickly.test`. Travaillez écran éteint ou les yeux ailleurs si possible : on entend mieux ce qui manque.

| | NVDA (Windows, Firefox ou Chrome) | VoiceOver (Mac, Safari) |
|---|---|---|
| Démarrer, arrêter | `Ctrl` `Alt` `N`, `Inser` `Q` | `Cmd` `F5` |
| Élément suivant | `↓` | `Ctrl` `Option` `→` |
| Lire depuis ici | `Inser` `↓` | `Ctrl` `Option` `A` |
| Titres, régions, liens | `Inser` `F7` | `Ctrl` `Option` `U`, puis `←` `→` |
| Relire l'élément focalisé | `Inser` `Tab` | `Ctrl` `Option` `F4` |
| Saisir dans un champ | `Inser` `Espace` change de mode | rien à faire |

Dans Safari, cochez d'abord *Réglages › Avancées › Appuyer sur Tab pour mettre en surbrillance chaque élément d'une page web*. Sans cela, Tab saute les liens.

## Grille

Notez **oui**, **non** ou ce que vous avez entendu.

| N° | À faire | Vous devez entendre | NVDA | VoiceOver |
|---|---|---|---|---|
| **Navigation** | | | | |
| 1 | Épreuves, puis le lien « Listes d'élèves » | Le titre de niveau 1 du nouvel écran | | |
| 2 | Nouvelle épreuve, envoyer sans titre | « Le formulaire contient 1 erreur », puis le lien vers le champ ; dans le champ, l'erreur est relue | | |
| 3 | Se déconnecter, demander un nouveau mot de passe avec une adresse quelconque | Le message « Si un compte existe… » | | |
| 4 | Dans une épreuve, parcourir la ligne des 7 étapes | Pour chacune : son nom, « terminée », « étape en cours » ou « à venir », et les points à traiter | | |
| **Éditeur de questions** | | | | |
| 5 | Lister les titres de l'écran Questions | Un titre par section et par question, dans l'ordre | | |
| 6 | Lire une question sans l'ouvrir | Type, points, énoncé, réponses ; « bonne réponse » après la bonne | | |
| 7 | Lire une question avec une formule | La formule, lue une seule fois et compréhensible | | |
| 8 | « Modifier la question 1 » | « Énoncé », champ de saisie ; après `Échap`, de nouveau « Modifier la question 1 » | | |
| 9 | Dans une réponse, `Entrée`, écrire, puis `Alt` `↑` | « Texte de la réponse… », puis « Réponse déplacée en… » | | |
| 10 | Menu « Actions : question 1 », flèches, « Monter » sur la première question | « Menu », le nom de chaque action ; « Monter » est annoncé indisponible | | |
| 11 | Supprimer la question, puis Annuler | « Question 1 supprimée. Bouton Annuler disponible », puis « Action annulée » | | |
| 12 | Écrire quelques mots et attendre | « Enregistré », sans être interrompu à chaque frappe | | |
| 13 | « Aperçu de la copie » | Le bouton passe à « développé » ; la région « Aperçu de la copie » se trouve dans la liste des régions | | |
| **Même sujet dans deux onglets** | | | | |
| 14 | Ouvrir le même sujet dans un second onglet, revenir au premier | « Ce sujet est aussi ouvert dans un autre onglet… », sans que le focus bouge | | |
| 15 | Modifier et laisser enregistrer dans le second, revenir au premier | « … la version affichée ici est dépassée » et le bouton « Charger la dernière version » | | |
| 16 | Sans recharger, modifier le premier | L'alerte de conflit aussitôt, puis trois choix : voir, abandonner, remplacer | | |
| **Correction** | | | | |
| 17 | Vérification : lire un point, activer « Cochée » | La description de l'extrait, puis la décision et le point suivant | | |
| 18 | Même écran, touches `C`, `N` et flèches | NVDA : elles n'agissent qu'en mode formulaire (`Inser` `Espace`), sinon NVDA les prend pour lui. Les boutons suffisent toujours | | |
| 19 | Identification, changer le filtre aux flèches | « Liste affichée : à régler, … » | | |
| 20 | Notes, parcourir le tableau cellule par cellule (`Ctrl` `Alt` flèches ; VoiceOver : `Ctrl` `Option` flèches) | L'en-tête de colonne avec chaque valeur | | |
| 21 | Ajuster le barème, changer les points d'une question | Le résumé de l'effet sur les notes, sans que le focus bouge | | |

Les points 12, 14, 16 et 17 sont les plus incertains : NVDA et VoiceOver ne traitent pas les annonces automatiques de la même façon.

## Signaler un écart

Ouvrez une issue avec le numéro du point, le lecteur d'écran, le navigateur, leurs versions et ce que vous avez entendu.
