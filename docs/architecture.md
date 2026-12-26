# Architecture

## Vue d'ensemble

```
Navigateur ── Turbo / Stimulus ── Twig ─┐
          └─ îlots Vue (UX Vue) ────────┤
                                        ├── Symfony 7.4 LTS (FrankenPHP)
                                        │      ├── PostgreSQL
                                        │      ├── Messenger ── worker Typst : génération des copies et du corrigé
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
                ├── Scoring (intégré) : barème (règles simples + barème détaillé, specs/bareme.md)
                ├── ScanFile ─1─n─ ScanPage (cases lues, décisions de vérification)
                └── StudentList (facultative, partagée entre épreuves)
User ─1─n─ StudentList ─1─n─ Student (numéro à 8 chiffres facultatif, nom, prénom)
```

- **Relationnel plutôt qu'un document JSON** : les questions et réponses ont une identité stable, nécessaire plus tard pour relier une case lue sur un scan à la réponse et pour garder les corrections quand le sujet change.
- **Héritage en une seule table** (`subject_item`, discriminant `kind` = `sec`, `grp`, `q`) : le sujet se lit d'une requête, dans l'ordre. Les codes reprennent le modèle JSON partagé avec l'éditeur Vue (`assets/vue/lib/subject.js`), qui reste le format d'échange entre le navigateur et le serveur.
- **Identifiant lisible** (`slug`) unique par enseignant : les adresses restent `/epreuves/{slug}/…`.
- Les copies ne sont pas stockées une à une : la graine du mélange suffit à les reconstruire.
- **Listes d'élèves** indépendantes des épreuves : une classe sert à plusieurs épreuves ; supprimer une liste laisse l'épreuve sans liste (`SET NULL`). Le nombre de copies imprimées ne dépend pas de la liste.
- **Import des listes** (`App\Roster\RosterParser`) : CSV ou cellules collées, séparateur et encodage (UTF-8, Windows-1252) devinés, colonnes reconnues par leur en-tête ou leur contenu, colonne unique « NOM Prénom » de Pronote découpée. Aperçu avant création, sans rien enregistrer. Les fichiers XLSX et ODS ne sont pas lus (il faudrait PhpSpreadsheet) : l'enseignant les enregistre en CSV ou colle les cellules.
- **Modifier une liste** (`/eleves/{id}/modifier`) : nom de la liste, chaque élève (corriger, retirer) et trois lignes d'ajout, sans JavaScript ; mêmes règles qu'à l'import (nom obligatoire, numéro de 4 à 12 chiffres, pas deux fois le même). Un élève retiré libère sa copie : les choix d'identification qui le désignaient sont ignorés.

## Comptes

Connexion par adresse e-mail et mot de passe (`form_login`, 12 caractères minimum, 5 essais par minute, « Rester connecté » 30 jours en option). Tout l'espace enseignant (`/epreuves`, `/eleves`, `/compte`) demande un compte ; connexion, inscription, mot de passe oublié et design system sont publics.

**Mot de passe oublié** (`App\Account\PasswordReset`) : lien à usage unique valable 1 heure, envoyé par e-mail ; seule son empreinte SHA-256 est enregistrée (`User::passwordResetHash`). La réponse à l'écran est la même que l'adresse ait un compte ou non, et une nouvelle demande n'est prise en compte qu'après 2 minutes. Le lien ouvert passe en session puis disparaît de l'adresse (historique, Referer). Changer le mot de passe, par ce lien ou depuis `/compte` (mot de passe actuel demandé), déconnecte les autres appareils : la session et « Rester connecté » dépendent de l'empreinte du mot de passe. 

**Confirmation de l'adresse** (`App\Account\EmailVerification`) : à l'inscription, un lien signé (`UriSigner`, 7 jours) porte le compte et l'empreinte de l'adresse, sans rien enregistrer ; `User::emailVerifiedAt` est renseigné à l'ouverture, connecté ou non. Un rappel avec « Renvoyer le lien » (un envoi toutes les 2 minutes) s'affiche sur l'accueil et le compte. Le cœur ne bloque rien sans confirmation ; l'offre hébergée pourra l'exiger. Les comptes existants et ceux créés par `app:compte:creer` sont tenus pour confirmés.

**Supprimer son compte** (`/compte/supprimer`, `App\Account\AccountDeletion`) : mot de passe demandé, puis la base efface en cascade épreuves, scans lus, listes et dépôts ; les fichiers (copies générées, scans, images, vignettes) sont retirés du disque. Les fichiers de chaque épreuve sont retirés par `App\Exam\ExamDeletion::removeFiles`.

**Supprimer une épreuve** (`/epreuves/{slug}/supprimer`, depuis la « Zone de danger » de Modifier, `App\Exam\ExamDeletion`) : récapitulatif de ce qui part (sujet, copies générées, scans et pages lues, identification, notes, lectures en cours) et de ce qui reste (liste d'élèves, dépôts de l'accueil), puis nom de l'épreuve à recopier (casse et espaces ignorés), jeton CSRF, propriétaire seul (404 sinon). La base efface en cascade `subject_item` et `scan_file` (→ `scan_page`) ; les fichiers (copies et mise en page, images du sujet, dossier des scans) sont retirés du disque. Les messages de lecture restés dans la file ne font plus rien (fichier introuvable) ; une lecture en cours au moment de la suppression retire les images qu'elle vient d'écrire (`ExamRepository::stillExists`). Les pages d'un dépôt de l'accueil déjà rattachées restent affichées « pour une épreuve supprimée ».

**Administration** (`/admin`, `App\Admin`, `AdminController`) : réservée au rôle `ROLE_SUPER_ADMIN`, qui se donne et se retire seulement en console (`app:admin:promouvoir`, `app:admin:retirer`, qui refuse de retirer le dernier). Il faut s'être connecté avec son mot de passe dans la session : « Rester connecté » ne suffit pas (`IS_AUTHENTICATED_FULLY`). Pas de `switch_user`. Écrans : liste des inscrits (recherche, filtres, tri, 50 par page ; dernière connexion `User::lastLoginAt` notée par `App\Security\LoginRecorder`), fiche d'un compte, suspension avec motif et réactivation, journal d'audit (`AdminAuditEntry`, jamais modifié ; adresses copiées pour rester lisibles après la suppression d'un compte). Un compte suspendu ne se connecte plus (`App\Security\UserChecker`, après le mot de passe pour ne pas révéler l'état du compte) et une session ouverte est fermée à la page suivante (`SuspendedSessionGuard`) ; ses données restent. On ne suspend ni soi-même ni un autre super-admin. Vie privée : l'administration ne voit que des nombres. Seul `UserDirectory` nomme les épreuves, dans un `COUNT` ; `AdminIsolationTest` vérifie que le contrôleur, `src/Admin` et `templates/admin` ne citent ni élèves, ni scans, ni contenu de sujet, et un super-admin reçoit 404 sur l'épreuve d'un autre comme tout le monde. Choix de David (15 décembre 2026) : l'administration et les comptes offerts vivent dans le cœur ; le bundle de l'offre hébergée n'ajoutera que quotas et paiement.

**Accès complet offert** (`AccessGrant`, `App\Account\Plan`) : depuis la fiche d'un inscrit, un super-admin offre un accès complet, sans abonnement, avec un motif. Par défaut sans fin ; une échéance est facultative (3 mois, 6 mois, 1 an ou un dernier jour, inclus, à l'heure française). Un seul accès en cours : en offrir un nouveau remplace l'ancien. Retrait avec motif. Tout va au journal d'audit. Choix de David (15 décembre 2026) : l'accès complet lève la limite de sujets. L'offre d'un compte se lit par `AccountPlans::for()` (fonction Twig `account_plan`), qui interroge les `PlanProviderInterface` : le cœur fournit `GrantPlanProvider`, l'offre hébergée ajoutera l'abonnement. La limite gratuite n'est pas encore appliquée (valeurs d'exemple dans la barre du haut) ; elle devra consulter `AccountPlans`. Case « Prévenir par e-mail », cochée par défaut : un e-mail à l'octroi, puis un rappel unique 14 jours avant l'échéance (`RemindExpiringAccess`, chaque nuit à 3 h 10 dans la planification `retention`).

**Tableau de bord et journal d'usage** (`App\Usage`, `UsageEvent`, `App\Admin\UsageStats`) : `/admin` montre des totaux (inscrits, nouveaux et connectés sur 30 jours, accès offerts, suspendus) et les 12 derniers mois. L'usage est noté au moment de l'action par `UsageRecorder` : épreuve créée ou dupliquée, copies générées (nombre), pages de scans lues, export des notes, téléchargement des copies annotées. Un genre, un nombre, une date et le compte : jamais de titre ni de contenu. La migration a repris les épreuves et les pages lues existantes. Après 24 mois, le compte est retiré des lignes et seuls les totaux restent (`AnonymizeOldUsage`, chaque nuit à 3 h 20) ; un compte supprimé fait de même (`ON DELETE SET NULL`). Les mois se comptent à l'heure du serveur (Europe/Paris en production). Ce journal servira aussi au futur quota.

**Santé du service** (`/admin/sante`, `App\Admin\ServiceHealth`) : nombre de fichiers de scans, de dépôts et de PDF par état, tâches en attente dans la file Messenger (alerte si la plus ancienne attend depuis plus de 10 minutes : worker arrêté), tâches du transport `failed` relancées ou abandonnées (au journal, avec le type de tâche et l'erreur), place occupée (scans, copies, images, base, disque libre ; mesure gardée 10 minutes). Les tables des épreuves, scans et PDF n'y sont lues que dans un `COUNT` : `AdminIsolationTest` vérifie aussi les tables citées dans le SQL de l'administration.

**Garde-fous d'une instance publique** : trois réglages dans `.env`, `0` pour couper une limite.

- `TICKLY_REGISTRATIONS_PER_HOUR` (20) : comptes créés en une heure depuis une même connexion (`App\Account\RegistrationLimit`, composant RateLimiter). Seules les inscriptions valides comptent. L'adresse IP n'est pas enregistrée, seulement son empreinte (HMAC) ; une adresse IPv6 compte pour son réseau /64. Le seuil laisse passer une salle de formation derrière une seule adresse. Compteurs dans `var/share` : une mise à jour en production les remet à zéro.
- `TICKLY_REGISTRATIONS_PER_DAY` (200) : comptes créés en 24 heures sur toute l'instance, comptés en base. Une fois atteint, l'inscription annonce une pause et `/admin/sante` le signale. `app:compte:creer` n'est pas limité.
- `TICKLY_STORAGE_PER_ACCOUNT_MB` (2048) : place par compte (`App\Storage\AccountStorage`), scans, copies générées et images, mesurée sur le disque à chaque demande. Au plafond, sont refusés : dépôt de scans, génération des copies, envoi d'image, duplication d'une épreuve avec images. La lecture des scans déjà déposés va toujours au bout, quitte à dépasser un peu. Avertissement à partir de 80 % sur Compte, Scans et Dépôts ; la fiche d'un inscrit montre sa place occupée. Le plafond est le même avec un accès complet offert.

**Données d'un compte et suppression (RGPD)** (`App\Account\AccountExport`, `AccountExportDelivery`) : une archive ZIP en formats ouverts (`compte.json`, sujets au format texte Tickly avec leurs images, notes et listes d'élèves en CSV ; ni scans ni PDF). L'enseignant la télécharge depuis la page Compte (rien n'est gardé sur le serveur). Depuis la fiche d'un inscrit, un super-admin la fait envoyer à la personne : l'archive est rangée dans `var/exports` sous un nom tiré au hasard, l'e-mail porte un lien signé valable 7 jours (`/donnees/{jeton}`, sans connexion, pour rester valable si le compte est supprimé), et `PurgeAccountExports` efface les archives plus anciennes chaque nuit à 3 h 30. L'administrateur ne voit ni le lien ni l'archive. La suppression par un super-admin demande un motif et l'adresse recopiée, propose l'envoi préalable des données (coché par défaut ; si l'e-mail ne part pas, rien n'est supprimé), et réutilise `AccountDeletion`. Ni soi-même ni un autre super-admin. Le journal garde l'adresse, le motif et l'auteur.

**Assistants IA** (`App\Assistant`, `/mcp`) : un enseignant connecte Claude, ChatGPT ou Le Chat, qui lit ses sujets et lui propose des questions (`QuestionProposal`) à relire avant qu'elles n'entrent dans le sujet. Rien sur les élèves, aucune suppression. Accès par OAuth 2.1 (`AssistantClient`, `AssistantAccess`, `AssistantToken`), retiré depuis la page Compte ou au changement de mot de passe. Détails et choix : [assistants-ia.md](assistants-ia.md).

**Verrou des copies générées** (`App\Exam\ExamLock`) : une fois les copies générées, tout ce qui change la copie imprimée ou sa lecture est refusé côté serveur : sujet enregistré par l'éditeur (409, code `locked`), import, champs de mise en page (désactivés dans le formulaire, donc ignorés même si on les force). Restent permis le corrigé (réponses justes), les barèmes et les points des questions à cocher ; avec des scans déposés, ces changements demandent une confirmation (`regrade` dans le JSON, case « Recalculer les notes » dans la mise en page), car les notes sont recalculées à l'affichage. Deux sorties : déverrouiller (`/deverrouiller`, case « J'ai compris », retire les copies, refusé tant que des scans existent) ou dupliquer l'épreuve pour une nouvelle version. Choix : pas de versions multiples dans une même épreuve, la duplication en tient lieu sans compliquer le modèle (scans, identification et notes restent attachés à une seule version du sujet).

**Dupliquer une épreuve** (`App\Exam\ExamDuplicator`, bouton dans « Modifier ») : sujet, mise en page, barème et liste d'élèves repris ; titre suivi de « (copie) », nouvelle adresse, nouvelle graine. Ni copies générées, ni scans, ni identification, ni notes : la nouvelle épreuve reprend à l'impression.

## Éditeur de questions

Le sujet se lit de haut en bas (`SubjectBlock.vue`) et un seul élément s'ouvre à la fois, sur place (`SubjectBlockForm.vue`). La liste des questions et l'aperçu de la copie se masquent : la liste est affichée d'office et ce choix est retenu sur l'appareil (`localStorage`), l'aperçu est masqué d'office. Sans la place à côté du sujet, ils s'ouvrent en panneau. Les seuils de largeur sont dans `QuestionEditor.vue`, pas dans le CSS. L'état et les actions sont dans `assets/vue/lib/editorStore.js` ; supprimer renvoie l'opération inverse, et non une copie de l'ancien sujet : « Annuler » ne perd donc pas ce qui a été saisi entre-temps.

## Focus et annonces

Turbo remplace la page sans la recharger : le focus serait perdu à chaque écran. `assets/lib/pageFocus.js` le place sur le récapitulatif des erreurs, le message de réussite ou, à défaut, le titre (`h1`). Un résultat affiché plus bas (aperçu d'une liste, vérification d'un import) porte `data-page-focus`. `assets/lib/frameFocus.js` rend le focus au même élément quand une zone se recharge seule. Un bouton occupé pendant un envoi prend `aria-disabled`, pas `disabled`, qui ferait perdre le focus. `tests/a11y/clavier.mjs` vérifie tout cela ; la passe au lecteur d'écran suit [verification-lecteur-ecran.md](verification-lecteur-ecran.md).

## Enregistrement du sujet

L'éditeur (îlot Vue) envoie le sujet entier en JSON (`PUT /epreuves/{slug}/sujet`, jeton CSRF dans l'en-tête `X-CSRF-Token`) une seconde après la dernière modification (`assets/vue/lib/autosave.js`). `App\Exam\SubjectMapper` valide la structure et remplace le sujet en base ; un refus renvoie un message lisible, affiché dans l'éditeur avec un bouton Réessayer. Après la génération des copies, un enregistrement les rend obsolètes (voir plus bas). À revoir avec la lecture des scans : un sujet déjà passé par les élèves ne devra plus être remplacé en entier.

**Sujet ouvert deux fois.** L'éditeur reçoit la version du sujet (`SubjectMapper::version`, empreinte du contenu, sans colonne en base) et la renvoie à chaque enregistrement. Si le sujet enregistré n'est plus celui-là (autre onglet, autre appareil, import, barème ajusté), le serveur n'écrit rien et répond 409, code `stale`, avec la version actuelle ; l'envoi automatique s'arrête jusqu'à ce que l'enseignant abandonne ses modifications ou remplace la version enregistrée. La comparaison et l'écriture se font sous un verrou de ligne sur l'épreuve. Une requête sans `version` n'est pas contrôlée. Après une réponse perdue, `createSubjectSaver` renvoie d'abord le sujet déjà envoyé, pour ne pas prendre son propre enregistrement pour celui d'un autre. Entre onglets d'un même navigateur, `assets/vue/lib/tabs.js` (BroadcastChannel) prévient dès l'ouverture, puis à chaque enregistrement.

## Formats de sujet

`src/Format/` lit les sujets écrits ailleurs et produit le modèle JSON de l'éditeur, ensuite validé par `SubjectMapper` :

- **Texte Tickly** (`TicklyText`) : même grammaire que `assets/vue/lib/textFormat.js`, en lecture et en écriture (téléchargement `sujet.txt`). Toute évolution de la syntaxe se fait des deux côtés, avec les tests correspondants.
- **AMC-TXT** (`AmcTxtImporter`, export `AmcTxtExporter`) : groupes, questions simples, multiples et ouvertes ; barèmes des questions, des réponses et par défaut traduits dans la syntaxe de Tickly par `AmcScoring` (spécification § 8), réglages sans équivalent signalés. Images non reprises. Le texte LaTeX est traduit par `LatexText` (sous-ensemble connu, rien n'est exécuté), les réglages de l'épreuve passent par `ImportResult::$settings`. Ce qui est repris ou non : [docs/amc-txt.md](amc-txt.md).
- **GIFT** (`GiftImporter`) : catégories, choix unique, multiple pondéré, vrai ou faux, développement. Réponses courtes, numériques et d'association reprises en réponse rédigée.

Chaque import renvoie des remarques en français sur ce qui n'a pas été repris tel quel ; elles s'affichent après l'import. `SubjectFormat::detect()` devine le format quand l'enseignant ne le précise pas.

## Génération des copies

`App\Print\CopyBuilder` prépare, pour chaque copie, le sujet dans l'ordre de cette copie ; `templates/typst/epreuve.typ` le met en page ; `App\Print\CopyGenerator` compile le tout avec Typst et garde le PDF dans `var/copies/`.

**Aperçu fidèle.** L'aperçu de l'éditeur et de l'écran Mise en page (`PaperPreview.vue`) reproduit `epreuve.typ` : mêmes éléments (en-tête, identification, consignes, feuille réponse séparée), mêmes libellés et mêmes proportions. Tailles, longueurs et libellés communs vivent dans `templates/typst/rendu.json`, lu par Typst et importé par l'aperçu ; en-tête et consignes de barème viennent de `CopyBuilder::previewSettings()` (fonction Twig `copy_preview`). Seules différences voulues : l'aperçu suit l'ordre du sujet sans mélange, ne coupe pas les pages et passe de 4 à 2 colonnes de réponses dans une colonne étroite. Les lignes de réponse des questions rédigées (`App\Exam\AnswerLines` : nombre, hauteur, pointillés, comme `lines`, `lineheight`, `dots` d'AMC) ont leurs valeurs par défaut dans les trois (PHP, JS, `rendu.json`), vérifiées par un test.

- **Mélange reproductible** : l'ordre d'une copie ne dépend que de la graine de l'épreuve (`exam.shuffle_seed`, tirée une fois) et du numéro de copie (`Random\Randomizer` sur `Xoshiro256StarStar`). Rien d'autre n'est stocké : la copie 12 se reconstruit à l'identique pour la correction (`key` : question et réponses d'origine, dans l'ordre affiché).
- **Règles** : les parties restent dans l'ordre et leurs questions se mélangent ; un texte commun garde ses questions rattachées, dans l'ordre ; les réponses se mélangent entre elles.
- **Formules** : les `$…$` des énoncés (LaTeX, comme KaTeX dans l'éditeur) sont convertis en mathématiques Typst par `App\Typst\LatexToTypst`. Une commande inconnue est écrite en toutes lettres plutôt que de bloquer la génération.
- **Feuille réponse** : séparée (sujet à lettres, puis feuille à cases avec repères) ou dans le sujet (maquette validée). Chaque copie et chaque feuille réponse commence sur une page impaire, pour le recto verso.
- **Sujet figé** : `exam.copies_generated_at` date la génération. Enregistrer le sujet ou la mise en page rend les copies obsolètes (le PDF est retiré) en gardant la graine.
- Repères ArUco et grille d'identification sont repris tels quels de `copie.typ`.
- **QR code de chaque page** (`App\Print\PageCode`, relu par `scanner/tickly_scanner/pagecode.py`) : `TK1:E42:C12:P3:B47C33`, soit format, épreuve, copie, page et clé d'intégrité (HMAC-SHA256 tronqué, clé dérivée de la graine de l'épreuve). Une page d'une autre épreuve ou un code mal lu est refusé. Symbole version 3, correction Q, 18 mm. Les modules sont calculés en PHP (`bacon/bacon-qr-code`) pour les 8 premières pages de chaque copie ; une copie plus longue relance la compilation avec davantage de pages. Toute évolution du format change le préfixe (TK2).
- **Nombre de copies** : choisi librement au moment de générer (1 à 2000, 30 par défaut), sans liste d'élèves. Les copies nominatives viendront en option avec les listes d'élèves.
- **Numéro d'élève** : de 4 à 12 chiffres, réglé par épreuve (`ExamSettings::idDigits`, 8 par défaut), décision de David. La grille de la copie et la lecture suivent ; la vérification compte les chiffres de la grille imprimée, pour que les copies déjà imprimées restent valables.
- **En tâche de fond** : « Générer les copies » enregistre une demande (`App\Entity\PrintJob`, une par épreuve et par document) et envoie `GeneratePrintDocument` au worker (transport `async`, comme la lecture des scans). Plusieurs centaines de copies prennent quelques minutes : aucune requête n'attend Typst. L'étape Impression se recharge seule (Turbo Frame, intervalle croissant) et annonce en attente, en cours, prêt ou échec (`role="status"`). Pendant la génération, le sujet est verrouillé (`ExamLock`) ; le nombre de copies demandé ne remplace l'ancien qu'avec des copies prêtes. Un échec (formule, image) est affiché sans nouvel essai automatique ; une demande sans nouvelle depuis 2 min (en attente) ou 30 min (en cours) est tenue pour interrompue et peut être relancée. Seule la copie n° 1 d'exemple reste immédiate.
- **Corrigé** (`App\Print\AnswerKeyBuilder`, `templates/typst/corrige.typ`) : bonnes réponses dans l'ordre du sujet, puis les lettres à cocher sur chaque copie avec le numéro de la question dans le sujet, reconstruits à partir de la graine. Préparé par le worker juste après les copies et gardé dans `var/copies/{id}.corrige.pdf` avec une empreinte de ses données : une bonne réponse changée après la génération (permis par le verrou) le fait préparer à nouveau à l'ouverture de l'étape Impression.

## Lecture des scans

`scanner/` est un paquet Python (OpenCV) qui lit les scans, hors de PHP : `python -m tickly_scanner --layout … --seed … --exam … scans.pdf` écrit un JSON par page. `make test-scanner` ; job CI dédié.

**Chaîne côté application.** À l'étape Scans, l'enseignant dépose des PDF ou des photos (`ScanUploadFormType` : 100 Mo et 20 fichiers par envoi). `ScanStorage` les range dans `var/scans/{épreuve}/` sous un nom aléatoire (jamais sous `public/`) ; chaque fichier devient un `ScanFile` et un message `ReadScanFile` part dans Messenger (transport Doctrine). Le **worker** (`messenger:consume async`, service `worker` de `compose.yaml`) appelle `ScanReader` :

- avec Docker, `PythonScanReader` envoie les chemins au service HTTP du conteneur **`scanner`** (`python -m tickly_scanner.server`, image `python:3.13-slim`, `SCANNER_URL`). Image séparée car OpenCV et PyMuPDF n'ont pas de paquets pour Alpine (musl), la base de l'image PHP. Le service n'accepte que des fichiers sous `var/` (volume partagé) et n'est pas publié ;
- sans Docker (`SCANNER_URL` vide), il lance la ligne de commande avec `SCANNER_PYTHON`.

Chaque page lue devient un `ScanPage` (copie, page, état et confiance de chaque case, points à vérifier). Un fichier illisible est marqué « illisible » sans arrêter les autres ; un lecteur injoignable laisse le fichier en attente, Messenger réessaie (30 s, 2 min, 8 min) et l'enseignant peut relancer. L'écran se recharge seul (Turbo Frame, intervalle croissant) tant qu'un fichier attend et annonce les changements dans une zone `role="status"`. `ScanSummary` fait le bilan en copies et en points à vérifier. Les scans sont supprimés avec leur épreuve ou un par un. Si les copies sont générées à nouveau, la lecture des fichiers en attente s'arrête (position des cases changée).

1. **Position des cases** : à la génération, chaque case lue (réponses, grille du numéro étudiant, notes des questions rédigées) pose une métadonnée `<tk-box>` dans `epreuve.typ`. `CopyGenerator` la relève par `typst query` et l'enregistre à côté du PDF (`var/copies/{id}.layout.json`), avec le début de chaque copie (`<tk-copy>`).
2. **Redressement** : les quatre repères ArUco donnent une homographie vers la page A4 à 8 px/mm. Avec trois repères (coin plié, agrafe), une transformation affine. Avec moins, la page part en vérification (`unaligned`).
3. **Identification** : le QR code donne la copie et la page ; une clé fausse ou une autre épreuve donne `foreign`, un QR illisible `unidentified`, une page vide `blank`.
4. **Cases** : part de l'intérieur de la case (0,6 mm de marge) plus sombre que le seuil encre/papier mesuré sur la page (noir des repères, blanc du papier). Au moins 35 % : cochée ; au plus 12 % : vide ; entre les deux : douteuse. Chaque case a une confiance de 0 (à vérifier) à 1.
5. **À vérifier** (`review`) : cases douteuses, plusieurs cases cochées à une question à réponse unique, colonne du numéro étudiant vide ou multiple. Ces cas iront à l'écran de vérification ; rien n'est deviné.

**Dépôt depuis l'accueil.** L'enseignant peut aussi déposer des scans de plusieurs épreuves en une fois (`/depots`, zone de dépôt sur la liste des épreuves). Chaque fichier devient un `ScanDeposit` (rangé dans `var/scans/depots/{enseignant}/`) et un message `SortScanDeposit`. `SortScanDepositHandler` demande au lecteur le QR code de chaque page (`tickly_scanner.sort`, route `/sort`, aperçu PNG de 800 px pour les pages non blanches), ne retient que les épreuves du déposant et vérifie la clé avec leur graine, puis rassemble les pages d'une même épreuve dans un nouveau PDF (`/split`) : un `ScanFile` ordinaire de l'épreuve, lu par `ReadScanFile`. Les pages sans QR code ni repère sont ignorées ; les autres (QR illisible, épreuve inconnue) restent « à rattacher à la main ». L'enseignant choisit alors l'épreuve, la copie et la page (`PageAttacher`, bornes tirées de la mise en page des copies) : la page devient un `ScanFile` lu sans son QR code (`ScanFile::force`, option `forced` du lecteur). « Retirer » un dépôt efface le fichier et ses aperçus, pas les pages déjà rattachées.

**Conservation des scans.** Les scans montrent l'écriture et le numéro des élèves : ils sont effacés 6 mois après leur dépôt (`App\Retention\ScanRetention`). Chaque nuit à 3 h, le planificateur Symfony (`RetentionSchedule`, transport `scheduler_retention` consommé par le worker) lance `ScanPurger`, aussi disponible en `bin/console app:scans:conservation [--simulation]`. Il envoie d'abord un e-mail par enseignant (Symfony Mailer, `MAILER_DSN`, `MAILER_SENDER`) qui liste les épreuves concernées, 14 jours avant ; rien n'est effacé tant que cet e-mail n'est pas parti depuis 14 jours (un avertissement tardif repousse donc l'effacement). Ensuite il efface le fichier déposé et les images des pages : `ScanFile::erasedAt` est renseigné, les `ScanPage` (cases, décisions, numéro lu) et donc l'identification et les notes restent. Les dépôts de l'accueil sont supprimés entièrement. Les écrans Scans et Dépôts annoncent la date d'effacement 14 jours avant. En développement, Mailpit reçoit les e-mails (http://localhost:6603).

**E-mails** (`App\Mail`) : un gabarit commun (`templates/email/base.html.twig` et `.txt.twig`), une feuille de style incorporée aux balises à l'envoi (`assets/styles/email.css`, `twig/cssinliner-extra`), le symbole joint au message, un pied avec la raison de réception et les mentions de l'éditeur (variables `TICKLY_*`, `MAILER_REPLY_TO`). `TicklyEmail` distingue les e-mails de service et d'information (désinscription obligatoire). Prévisualisation en développement sur `/dev/e-mails`, envoi d'essai par `app:e-mails:essai`. Détails : [e-mails.md](e-mails.md).

**Vérification.** Le lecteur enregistre redressée (PNG, 8 px/mm, `var/scans/{épreuve}/pages/{fichier}/`) chaque page qui a des points à vérifier. `ReviewCases` en tire les points à trancher : case à moitié noircie (cochée ou non), plusieurs cases à une question à réponse unique (garder l'une, ou aucune), numéro d'élève incomplet (l'enseignant le recopie). Chaque point porte la zone à montrer et les cases à entourer, en mm : l'îlot `VerificationQueue` découpe l'extrait dans l'image avec un `viewBox` SVG. Les décisions sont enregistrées une à une dans `ScanPage::decisions` (clés `box:N`, `q:N`, `id`) ; quand il n'en reste plus, l'étape est terminée. Les images ne sont servies qu'à l'enseignant de l'épreuve.

**Identification.** Le lecteur garde aussi l'image de chaque page qui porte la grille du numéro étudiant. `CopySheets` relève, par copie, le numéro lu (ou recopié à la vérification) et la zone « Nom, Prénom » à gauche de la grille. `Identification` rapproche les copies de la liste d'élèves rattachée à l'épreuve : numéro porté par un seul élève, reconnu ; même élève désigné par deux copies, conflit ; numéro inconnu ou illisible, à régler. Pour une copie à régler, les élèves sans copie dont le numéro diffère d'un ou deux chiffres sont proposés en premier ; l'enseignant décide d'après le nom écrit, montré en extrait. Ses choix (élève d'une copie, copie écartée, motif d'absence) sont dans `Exam::identification` (JSON) et s'effacent si l'épreuve change de liste. L'étape se valide quand plus aucune copie n'est à régler.

Les tests compilent les copies d'exemple (`templates/typst/exemple.json`, régénéré par `bin/console app:copie:exemple`), les rendent comme un scanner à 150 ou 200 ppp, puis les dégradent (`scanner/tests/scanlike.py`) : rotation jusqu'à 4°, page à l'envers ou en paysage, décalage de 5 mm, réduction à 94 %, perspective, bruit, flou, papier gris, JPEG qualité 40, poussières, et tout cela combiné.

Ce que la simulation ne couvre pas, à valider avec de vrais scans : la réaction du copieur de l'établissement (seuils noir et blanc automatiques, nettoyage du fond, redressement automatique), le papier fin qui laisse voir le verso, les cases cochées au crayon à papier, au stylo bleu clair ou au surligneur, les ratures et le correcteur blanc, les feuilles froissées ou agrafées sur un repère, et le bourrage qui étire une page.

## Notes

Barème détaillé (réglages par épreuve, section, question et réponse, note finale) : spécification fonctionnelle dans [specs/bareme.md](specs/bareme.md), seule référence du moteur `App\Grading\Rules`.

`ExamGrades` calcule les notes à chaque affichage : pas de note enregistrée, donc un changement de barème ou une décision de vérification se répercute aussitôt. Pour chaque élève rapproché d'une copie :

1. `CopyBuilder::answerKey` reconstruit la copie à partir de la graine : numéro de chaque question sur la copie et ordre des réponses affichées. Les notes supposent que le sujet n'a pas changé depuis l'impression (le sujet modifié rend les copies obsolètes à l'écran Impression).
2. `CopyMarks` relève les cases cochées de la copie, décisions de la vérification appliquées (`box:N`, `q:N`).
3. `Grader` applique le barème (`App\Grading\Rules`, niveaux réunis par `ScoringStrategies`), comme les règles imprimées sur la copie : réponse unique (pénalité réglable pour une case fausse, 0 sans réponse ou avec plusieurs cases), plusieurs réponses (tout ou rien, prorata des cases justes, ou un point retiré par case fausse, plancher à 0 ; aucune case cochée vaut 0 sauf s'il n'y avait pas de bonne réponse), question rédigée (note cochée par l'enseignant, la plus haute si plusieurs). Les réponses contradictoires et les questions rédigées sans note sont signalées « à revoir ».
4. Note finale (`FinalMarks` → `Rules\FinalMark`) : sur 20 au quart ou au demi-point, total brut, ou réglée en détail (`FinalGrade`).

**Copies incomplètes** : une page à cases jamais reçue ou illisible fait compter ses questions comme non répondues. `ExamGrades` compare les pages lues à la mise en page des copies (`CopyLayout::answerPages`) ; l'écran Notes prévient et le CSV le dit dans sa colonne « Remarque ».

Export CSV (`GradesCsv`) : point-virgule, virgule décimale, UTF-8 avec BOM, une cellule qui commencerait par `=`, `+`, `-` ou `@` est neutralisée. Un élève sans copie apparaît « Sans copie » tant que l'identification n'est pas validée, puis « Absent » ou le motif choisi.

**Ajuster le barème** (`/epreuves/{slug}/notes/bareme`, `GradingController`, `App\Grading\GradingTrials`) : tout ce qui fait les notes sans changer la copie tient dans un `GradingSettings` (règles, note finale et, par question, points, bonnes réponses, barème, place dans les notes). L'essai est gardé en session ; `GradingTrials::compare` l'applique à l'épreuve en mémoire, calcule les notes et remet l'épreuve en l'état, sans rien enregistrer. L'essai tombe si le sujet ou le barème change ailleurs. À l'enregistrement, le barème remplacé est gardé (`GradingVersion` : réglages et moyenne, jamais de note d'élève ; le premier et les neuf plus récents) et peut être repris à l'essai. Les changements faits dans l'éditeur ou à l'étape Mise en page n'y ajoutent pas de version. Une question peut ne pas compter ou donner ses points à tous (`QuestionCounting`, dans `Exam::questionCountings`, par position) : ce choix ne touche ni le sujet, ni les copies, ni le corrigé, et s'efface si le sujet change. Les points d'une question rédigée restent fixes : ses cases sont imprimées.

**Copies annotées** (`CopyAnnotator`) : pour une copie ou pour toutes, PHP prépare les marques à partir des cases lues et du corrigé de la copie (case juste cochée : coche ; case fausse cochée : croix ; bonne réponse oubliée : cercle ; note cochée d'une question rédigée : cercle), les points de chaque question dans la marge et la note en bas de la première page. Le lecteur (`/annotate`, `tickly_scanner.annotate`) les dessine en rouge sur les pages redressées avec pymupdf et rend un PDF, envoyé puis supprimé. Indisponible une fois les scans effacés (conservation). L'export CSV des notes, une fois vérification et identification terminées, fait passer l'épreuve à « Terminée ».

## Données d'exemple

Toutes les étapes fonctionnent sur l'épreuve enregistrée. `make db` crée le compte de démonstration et y charge quatre épreuves d'exemple (`app:demo:charger`). L'épreuve « derivation » reçoit des pages lues sans image (`DemoData::scanPages`, plus une page de réponses par copie cochée d'après les résultats simulés des élèves) et la liste « 1re spé maths, groupes A et B » (52 élèves) : vérification, identification (un conflit, un numéro incomplet) et notes ne sont pas vides.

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

Le cœur n'affiche ni quota ni abonnement (barre du haut, écran Compte) : le bundle ajoutera les siens par un point d'extension.

## Questions ouvertes

- Feuille réponse séparée par défaut ou réponses dans le sujet.
- Longueur de l'identifiant élève par établissement (8 chiffres dans les maquettes).
- Hébergeur (France) et stratégie de stockage des scans.
- Pilotes d'import/export (Pronote, Apogée, Moodle) après la v1.
