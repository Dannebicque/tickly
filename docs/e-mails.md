# E-mails

Tous les e-mails de Tickly partagent un gabarit, une feuille de style et un pied. Ce document dit comment ils sont faits, et comment en ajouter un.

## Les e-mails envoyés

| Nom | Quand | Sorte | Lien et validité |
|---|---|---|---|
| `email_verification` | Inscription, nouvel envoi depuis le compte | Service | Lien signé, 7 jours |
| `password_reset` | Mot de passe oublié | Service | Lien à usage unique, 60 minutes |
| `retention_warning` | 14 jours avant l'effacement des scans | Service | Liens vers les épreuves |
| `access_granted` | Accès complet offert (case « Prévenir par e-mail ») | Service | |
| `access_reminder` | 14 jours avant la fin d'un accès offert | Service | |
| `account_export` | Données envoyées par un administrateur (demande RGPD, avant une suppression) | Service | Lien signé vers une archive, 7 jours |

**Service** (transactionnel) : suite d'une action sur le compte. Pas de lien de désinscription ; le pied dit pourquoi la personne reçoit le message. **Information** (nouveautés, lettre) : aucune pour l'instant ; `TicklyEmail::information()` exige un lien de désinscription, affiché dans le pied et envoyé en en-tête `List-Unsubscribe` avec la désinscription en un clic (RFC 8058).

## Voir les e-mails

- En développement : **http://localhost:6600/dev/e-mails**, chaque e-mail en HTML (thème clair ou sombre selon le système) et en texte, avec des données d'exemple, et la liste des mentions encore vides.
- Dans une vraie messagerie : `make e-mails-essai EMAIL=vous@exemple.fr` envoie un exemplaire de chacun (objet préfixé « [Essai] »). En développement ils arrivent dans Mailpit (http://localhost:6603), qui montre aussi la compatibilité HTML par messagerie. En production, la commande `bin/console app:e-mails:essai` passe par le vrai SMTP.

## Ce que contient chaque e-mail

- **Objet** clair, sans préfixe « Tickly : » (le nom de l'expéditeur le dit déjà), repris dans le `<title>` du document.
- **Pré-en-tête** : la phrase d'aperçu dans la boîte de réception (bloc `preheader`).
- **En-tête** : symbole (tuile du favicon, PNG 2× joint au message, lisible sur fond clair comme sombre, `alt` vide car suivi du mot) et « Tickly » en texte réel.
- **Un titre** `h1`, le texte, **un bouton d'action** au plus. Pour les liens sensibles : lien en clair sous le bouton, durée de validité et encadré « Vous n'avez rien demandé ? ».
- **Signature** « L'équipe Tickly ».
- **Pied** : pourquoi la personne reçoit le message, sorte de message (service ou désinscription), comment nous écrire, absence de pistage, éditeur du service, liens Confidentialité et Mentions légales.
- **Version texte** systématique (multipart), même plan que le HTML, liens en clair.

## Réglages (variables d'environnement)

| Variable | Rôle | Vide |
|---|---|---|
| `MAILER_SENDER` | Expéditeur, `Tickly <adresse>` | obligatoire |
| `MAILER_REPLY_TO` | Adresse qui reçoit les réponses (en-tête `Reply-To`) | le pied dit que les réponses ne sont pas lues |
| `TICKLY_PUBLISHER_NAME` | Éditeur du service : nom ou raison sociale | omis |
| `TICKLY_PUBLISHER_ADDRESS` | Adresse postale de l'éditeur | omise |
| `TICKLY_SUPPORT_EMAIL` | Contact pour l'aide | omis |
| `TICKLY_PRIVACY_URL` | Politique de confidentialité tenue ailleurs | page `/confidentialite` de Tickly |
| `TICKLY_LEGAL_URL` | Mentions légales tenues ailleurs | page `/mentions-legales` de Tickly |
| `TICKLY_HOSTING` | Hébergeur (nom, adresse, téléphone), pour les pages légales | « non renseigné » |

Aucune valeur n'est inventée : une variable vide retire sa ligne. `/dev/e-mails` liste celles qui manquent. L'expéditeur et la réponse sont ajoutés à l'envoi par `MailEnvelopeSubscriber` ; chaque message porte aussi `Auto-Submitted: auto-generated` (pas de réponse d'absence en retour).

## Tenue dans les messageries

- Mise en page en tableaux (`role="presentation"`), 600 px au plus, tableau fantôme pour Outlook Windows.
- Styles écrits une fois dans `assets/styles/email.css`, incorporés aux balises à l'envoi (filtre `inline_css`, `twig/cssinliner-extra`) pour les messageries qui retirent `<style>`. Les règles `@media` (petit écran, mode sombre) restent dans `<style>`.
- Polices : Figtree si elle est installée, sinon la police système. Aucune police, image ou feuille distante : rien à charger, rien à pister.
- Mode sombre : `color-scheme` et `prefers-color-scheme` (Apple Mail, Outlook macOS et iOS, Thunderbird…), attributs `data-ogsc` (Outlook.com). Gmail applique sa propre inversion. Couleurs copiées des jetons : texte ≥ 4,5:1, bouton 7,79:1 en clair et 8,79:1 en sombre.
- Accessibilité : `lang="fr"`, `role="article"` nommé par l'objet, un seul `h1`, liens soulignés, information jamais portée par la seule couleur (encadrés titrés), bouton de 44 px de haut. Audit axe-core clair et sombre sur `/dev/e-mails/*` (`make a11y`, en développement).

## Ajouter un e-mail

1. Construire le message avec `TicklyEmail::transactional($to, $objet, 'mon_email', $contexte)` (ou `information(…, $lienDesinscription)`), dans une méthode publique du service qui l'envoie, pour que la prévisualisation utilise le même code.
2. Écrire `templates/email/mon_email.html.twig` (étend `email/base.html.twig`, blocs `preheader`, `heading`, `body`, `reason` ; macros `email/_macros.html.twig` : `button`, `notice`) et `mon_email.txt.twig` (étend `email/base.txt.twig`).
3. L'ajouter à `App\Mail\MailPreviews` (catalogue et données d'exemple) et à `EMAILS` dans `tests/a11y/pages.mjs` : les tests de `tests/Controller/MailTest.php` le vérifient alors comme les autres.
