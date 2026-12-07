#!/bin/sh
# Sauvegarde de Tickly : base PostgreSQL (pg_dump) et fichiers (copies, scans, images).
# À lancer chaque nuit par cron, par exemple à 3 h :
#   0 3 * * * /srv/tickly/sauvegarde.sh >> /var/log/tickly-sauvegarde.log 2>&1
set -eu
cd "$(dirname "$0")"

setting() { sed -n "s/^$1=//p" .env | tail -n 1 | sed 's/^"\(.*\)"$/\1/'; }

DATABASE_URL=$(setting DATABASE_URL)
DIR=$(setting BACKUP_DIR); DIR=${DIR:-/srv/sauvegardes/tickly}
DAYS=$(setting BACKUP_DAYS); DAYS=${DAYS:-14}
PG_IMAGE=$(setting BACKUP_PG_IMAGE); PG_IMAGE=${PG_IMAGE:-postgres:17-alpine}
DB_NETWORK=$(setting BACKUP_DB_NETWORK); DB_NETWORK=${DB_NETWORK:-web}
DATE=$(date +%Y-%m-%d_%H%M)

mkdir -p "$DIR"
chmod 700 "$DIR"

# pg_dump ne connaît pas les paramètres Doctrine (?serverVersion=…) : on les retire
echo "→ Base de données"
docker run --rm --network "$DB_NETWORK" "$PG_IMAGE" \
    pg_dump --format=custom --no-owner "${DATABASE_URL%%\?*}" > "$DIR/base-$DATE.dump"

echo "→ Fichiers (copies, scans, images)"
docker run --rm \
    -v tickly_copies:/donnees/copies:ro \
    -v tickly_scans:/donnees/scans:ro \
    -v tickly_images:/donnees/images:ro \
    -v "$DIR":/sauvegarde \
    alpine tar czf "/sauvegarde/fichiers-$DATE.tar.gz" -C /donnees .

echo "→ Suppression des sauvegardes de plus de $DAYS jours"
find "$DIR" -maxdepth 1 -type f \( -name 'base-*.dump' -o -name 'fichiers-*.tar.gz' \) -mtime +"$DAYS" -delete

ls -lh "$DIR" | tail -n 4
echo "✓ Sauvegarde terminée : $DIR"
