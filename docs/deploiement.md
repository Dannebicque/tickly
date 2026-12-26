# Mettre Tickly en ligne (VPS Docker + Traefik)

Ce guide installe Tickly sur un serveur où Traefik sert déjà plusieurs projets en HTTPS. Tickly y ajoute quatre conteneurs, construits ou téléchargés sur le serveur :

| Conteneur | Rôle | Exposé |
|---|---|---|
| `php` | site (FrankenPHP + PHP 8.4, Typst pour les copies), joue les migrations au démarrage | oui, par Traefik |
| `worker` | tâches de fond : génération des copies et du corrigé (Typst), lecture des scans, conservation des scans chaque nuit | non |
| `scanner` | lecture des cases et des QR (Python + OpenCV) | non, réseau interne |
| `database` | PostgreSQL 17, propre à Tickly | non, réseau interne |

Seul `php` rejoint le réseau de Traefik ; les autres restent sur le réseau interne du projet. Pour utiliser plutôt un PostgreSQL commun au VPS, voir [PostgreSQL commun](#postgresql-commun).

Les fichiers propres au serveur sont dans [`deploy/`](../deploy/) : `docker-compose.yaml`, `.env.example`, `deploy.sh`, `sauvegarde.sh`.

## Ce qu'il faut avant de commencer

- Traefik v2 ou v3 avec un réseau Docker externe `web`, un point d'entrée `websecure` (443) et un résolveur de certificats `le`. D'autres noms ? Adaptez les `labels` de `docker-compose.yaml`.
- Un enregistrement DNS `tickly.davidannebicque.com` (A, et AAAA si IPv6) vers le VPS.
- Environ 3 Go de disque pour les images, plus la place des scans (conservés 6 mois).
- Des accès SMTP pour les e-mails (confirmation d'adresse, mot de passe oublié, avertissements de conservation).

## 1. Préparer le dossier du projet

Disposition sur le VPS (exemple dans `/srv/tickly`) :

```
/srv/tickly/
├── docker-compose.yaml   copié depuis tickly-src/deploy/
├── .env                  réglages et secrets, jamais versionné
├── deploy.sh             copié depuis tickly-src/deploy/
├── sauvegarde.sh         copié depuis tickly-src/deploy/
└── tickly-src/           dépôt git
```

```bash
sudo mkdir -p /srv/tickly && sudo chown "$USER" /srv/tickly
cd /srv/tickly
git clone https://github.com/Dannebicque/tickly.git tickly-src
cp tickly-src/deploy/docker-compose.yaml tickly-src/deploy/deploy.sh tickly-src/deploy/sauvegarde.sh .
cp tickly-src/deploy/.env.example .env
chmod 600 .env
```

## 2. Remplir `.env`

Ouvrez `.env` et complétez chaque ligne. Les points importants :

- `APP_SECRET` : `openssl rand -hex 32`, à générer une fois et à garder.
- `POSTGRES_PASSWORD` : `openssl rand -hex 24`, à reporter tel quel dans `DATABASE_URL` à la place de `MEME_MOT_DE_PASSE`. La base est créée au premier démarrage, ses tables par les migrations.
- `MAILER_DSN` : `smtp://utilisateur:motdepasse@smtp.exemple.fr:587` (STARTTLS) ou `smtps://…:465` (SSL). Testez l'envoi à l'étape 4.
- `MAILER_SENDER` : une adresse que votre SMTP a le droit d'utiliser (SPF/DKIM du domaine), sinon les messages partent en indésirables.
- Pages Confidentialité et Mentions légales : elles reprennent `TICKLY_PUBLISHER_NAME`, `TICKLY_PUBLISHER_ADDRESS`, `TICKLY_SUPPORT_EMAIL` et `TICKLY_HOSTING` (hébergeur : nom, adresse, téléphone). Remplissez-les et relisez les deux pages avant d'ouvrir les inscriptions.
- Garde-fous contre les abus : `TICKLY_REGISTRATIONS_PER_HOUR` (20 comptes par heure et par connexion), `TICKLY_REGISTRATIONS_PER_DAY` (200 comptes en 24 heures) et `TICKLY_STORAGE_PER_ACCOUNT_MB` (2048 Mo par compte). `0` coupe la limite ; absents, ces réglages prennent les valeurs entre parenthèses. Réglez la place par compte selon le disque du serveur et le nombre d'inscrits attendu. Après un changement : `docker compose up -d`.
- Pied des e-mails : `MAILER_REPLY_TO` (adresse qui reçoit les réponses), `TICKLY_PUBLISHER_NAME` et `TICKLY_PUBLISHER_ADDRESS` (éditeur du service), `TICKLY_SUPPORT_EMAIL`, `TICKLY_PRIVACY_URL`, `TICKLY_LEGAL_URL`. Une valeur vide retire sa ligne ; voir [e-mails.md](e-mails.md). Désactivez le suivi des ouvertures et des clics si votre fournisseur SMTP en propose : le pied des e-mails annonce qu'il n'y en a pas.

## 3. Premier démarrage

```bash
cd /srv/tickly
./deploy.sh
```

Le script récupère `main`, construit les images (10 minutes environ la première fois), démarre les conteneurs et attend qu'ils soient prêts. PostgreSQL démarre, puis le conteneur `php` attend la base, joue les migrations, puis Traefik l'expose dès que son contrôle de santé passe.

En cas d'échec :

```bash
docker compose ps              # état de chaque conteneur
docker compose logs php        # base injoignable, migration en erreur…
docker compose logs worker scanner database
```

## 4. Vérifier

1. Ouvrez https://tickly.davidannebicque.com : la page d'accueil s'affiche, avec un certificat valide.
2. Créez un compte depuis « Inscription » (ou en ligne de commande, ci-dessous). L'e-mail de confirmation doit arriver.
3. Créez une épreuve courte, générez 2 copies, imprimez-les, cochez-les, scannez-les et déposez le PDF. La génération des copies et la lecture se font en tâche de fond, dans le conteneur `worker` (`docker compose logs -f worker`) : si l'étape Impression reste sur « Génération en attente », le worker ne tourne pas.

4. Assistants IA (facultatif) : rien à régler. `curl -i -X POST https://tickly.davidannebicque.com/mcp` doit répondre 401. Connectez ensuite un assistant depuis Compte › Assistants IA ; voir [assistants-ia.md](assistants-ia.md).

Créer un compte sans passer par le site :

```bash
docker compose exec php bin/console app:compte:creer prenom.nom@exemple.fr --nom="Prénom Nom"
```

Donner le rôle super-admin à un compte existant (administration sur `/admin`, après une connexion par mot de passe) ; `app:admin:retirer` le retire :

```bash
docker compose exec php bin/console app:admin:promouvoir prenom.nom@exemple.fr
```

Tester l'envoi d'e-mails :

```bash
docker compose exec php bin/console mailer:test vous@exemple.fr
```

## 5. Mettre à jour

```bash
cd /srv/tickly
./deploy.sh                 # dernière version de main
./deploy.sh ma-branche      # tester une branche (une PR) avant de la fusionner
./deploy.sh --pull          # idem, en téléchargeant aussi les nouvelles images de base
```

Une mise à jour courante ne reconstruit pas tout : Docker garde en cache les couches déjà construites (PHP et ses extensions, Typst, Python et OpenCV, dépendances Composer et npm). Seules les étapes touchées par la PR sont refaites : les dépendances si `composer.lock` ou `package-lock.json` changent, les assets si `assets/` change, la copie du code dans tous les cas. Le service `scanner` n'est reconstruit que si `scanner/` change, et seuls les conteneurs dont l'image a changé redémarrent.

`--pull` télécharge les dernières images de base (FrankenPHP, Python, Node, PostgreSQL) et reconstruit donc tout, en plusieurs minutes. Lancez-le une fois par mois environ pour les correctifs de sécurité, ou après une alerte sur PHP ou Alpine.

Les migrations se jouent au redémarrage de `php`. Les sessions sont sur un volume : une mise à jour ne déconnecte pas les enseignants. Si `deploy.sh` signale que `docker-compose.yaml` a changé dans le dépôt, comparez et recopiez-le.

Revenir à une version précédente :

```bash
git -C tickly-src log --oneline -10       # repérer le commit voulu
git -C tickly-src checkout <commit>
docker compose build && docker compose up -d --wait
```

`./deploy.sh` remet ensuite sur `main`. Une migration déjà jouée ne s'annule pas d'elle-même : restaurez la sauvegarde de la base si la version précédente ne la comprend pas.

### Dépendances vulnérables

Chaque jour, GitHub Actions compare les versions figées (Composer, npm, pip) aux failles connues (`.github/workflows/dependances.yaml`). À partir d'une gravité moyenne (toute gravité pour Python), une issue « Dépendances vulnérables » s'ouvre, assignée au propriétaire du dépôt ; elle se ferme seule une fois les versions corrigées. Le même contrôle se lance avec `make audit`. Il ne couvre pas les images de base : c'est le rôle de `./deploy.sh --pull`.

GitHub suspend les contrôles programmés d'un dépôt public resté 60 jours sans activité : relancez-le alors depuis l'onglet Actions.

## 6. Sauvegardes

À sauvegarder : la base (comptes, épreuves, notes, volume `tickly_database`) et trois volumes de fichiers, `tickly_copies` (copies générées), `tickly_scans` (scans des élèves, données personnelles) et `tickly_images` (images des sujets).

`sauvegarde.sh` fait les deux et garde `BACKUP_DAYS` jours (14 par défaut) dans `BACKUP_DIR` :

```bash
./sauvegarde.sh
```

Chaque nuit à 3 h (`crontab -e`) :

```
0 3 * * * /srv/tickly/sauvegarde.sh >> /var/log/tickly-sauvegarde.log 2>&1
```

Copiez aussi `BACKUP_DIR` hors du VPS (stockage distant, `rclone`, `restic`…) : une sauvegarde sur le même disque ne protège pas d'une panne du serveur.

Restaurer :

```bash
docker compose stop php worker
docker compose exec -T database pg_restore --clean --if-exists --no-owner -U tickly -d tickly \
  < /srv/sauvegardes/tickly/base-AAAA-MM-JJ_HHMM.dump
docker run --rm -v tickly_copies:/donnees/copies -v tickly_scans:/donnees/scans -v tickly_images:/donnees/images \
  -v /srv/sauvegardes/tickly:/sauvegarde alpine tar xzf /sauvegarde/fichiers-AAAA-MM-JJ_HHMM.tar.gz -C /donnees
docker compose up -d
```

## Données personnelles

Les scans contiennent l'écriture et le numéro des élèves. Pour une phase de test avec des collègues :

- les scans sont supprimés automatiquement après 6 mois, avec un e-mail de préavis ;
- `.env` et `BACKUP_DIR` ne sont lisibles que par vous (`chmod 600` / `700`) ;
- prévenez les testeurs que le service est en test et peut être réinitialisé.

## Cas particuliers

### PostgreSQL commun

Pour utiliser un serveur PostgreSQL déjà présent sur le VPS au lieu du conteneur `database` :

1. Créez la base et l'utilisateur dans ce serveur :
   ```bash
   docker exec -it <conteneur-postgres> psql -U postgres \
     -c "CREATE ROLE tickly LOGIN PASSWORD 'un-mot-de-passe-long';" \
     -c "CREATE DATABASE tickly OWNER tickly ENCODING 'UTF8';"
   ```
2. Dans `docker-compose.yaml`, supprimez le service `database` et son volume, retirez `database` des `depends_on` de `php`, et branchez `php` et `worker` sur le réseau de ce serveur (déclaré `external: true` dans `networks`).
3. Dans `.env`, mettez le nom du conteneur comme hôte de `DATABASE_URL` et sa version majeure dans `serverVersion`.
4. Dans `sauvegarde.sh`, faites le `pg_dump` dans ce conteneur (`docker exec <conteneur-postgres> pg_dump …`).

### Gros dépôts de scans

Le PHP accepte jusqu'à 512 Mo par envoi. Si Traefik coupe les longs envois (connexion lente, erreur 499 ou 504), augmentez `readTimeout` du point d'entrée `websecure` dans la configuration statique de Traefik (`entryPoints.websecure.transport.respondingTimeouts.readTimeout`, 60 s par défaut en v3).

### En-têtes de sécurité

Les en-têtes (HSTS, CSP, `nosniff`, refus de l'affichage en cadre) sont posés par Traefik. La CSP autorise le seul script en ligne de Tickly (choix du thème dans `templates/base.html.twig`) par son empreinte : si ce script change, recalculez-la, sinon le thème choisi n'est plus appliqué avant l'affichage :

```bash
python3 -c "import hashlib,base64,re;s=open('templates/base.html.twig').read();print(base64.b64encode(hashlib.sha256(re.search(r'<script>(.*?)</script>',s).group(1).encode()).digest()).decode())"
```

### Construire l'image sur un poste

`make image-prod` construit l'image de production en local, pour vérifier qu'elle se construit avant de déployer.
