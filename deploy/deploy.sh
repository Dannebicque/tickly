#!/bin/sh
# Met Tickly à jour sur le VPS : récupère la branche (main par défaut), reconstruit les
# images et redémarre. Les migrations sont jouées au démarrage du conteneur php.
#   ./deploy.sh                    déploie main
#   ./deploy.sh ma-branche         déploie une autre branche (test d'une PR)
#   ./deploy.sh --pull [branche]   télécharge aussi les nouvelles images de base (PHP, Python,
#                                  Node, PostgreSQL) : mises à jour de sécurité, une fois par mois environ
# Sans --pull, Docker réutilise ses couches en cache : seules les étapes touchées par la
# PR sont refaites (dépendances si composer.lock ou package-lock.json changent, assets si
# assets/ change, code dans tous les cas), et seuls les conteneurs dont l'image a changé
# redémarrent.
set -eu
cd "$(dirname "$0")"

PULL=
if [ "${1:-}" = "--pull" ]; then
    PULL=--pull
    shift
fi
BRANCH=${1:-main}
SRC=tickly-src

[ -f .env ] || { echo "Fichier .env absent : copiez $SRC/deploy/.env.example en .env et remplissez-le." >&2; exit 1; }

echo "→ Récupération de $BRANCH"
git -C "$SRC" fetch --prune origin
git -C "$SRC" checkout -q "$BRANCH"
git -C "$SRC" pull -q --ff-only origin "$BRANCH"
echo "  $(git -C "$SRC" log -1 --format='%h %s')"

for f in docker-compose.yaml deploy.sh sauvegarde.sh; do
    if ! cmp -s "$SRC/deploy/$f" "$f"; then
        echo "⚠ $f diffère de $SRC/deploy/$f : comparez avec « diff $SRC/deploy/$f $f »."
    fi
done

if [ -n "$PULL" ]; then
    echo "→ Construction des images (images de base mises à jour : reconstruction complète)"
else
    echo "→ Construction des images (couches en cache réutilisées)"
fi
docker compose build $PULL
[ -z "$PULL" ] || docker compose pull --quiet database

echo "→ Redémarrage (migrations au démarrage de php)"
docker compose up -d --remove-orphans --wait

docker image prune -f >/dev/null
docker compose ps
echo "✓ Tickly est à jour : https://$(sed -n 's/^TICKLY_DOMAIN=//p' .env)"
