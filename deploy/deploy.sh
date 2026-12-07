#!/bin/sh
# Met Tickly à jour sur le VPS : récupère la branche (main par défaut), reconstruit les
# images et redémarre. Les migrations sont jouées au démarrage du conteneur php.
#   ./deploy.sh            déploie main
#   ./deploy.sh ma-branche déploie une autre branche (test d'une PR)
set -eu
cd "$(dirname "$0")"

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

echo "→ Construction des images"
docker compose build --pull

echo "→ Redémarrage (migrations au démarrage de php)"
docker compose up -d --remove-orphans --wait

docker image prune -f >/dev/null
docker compose ps
echo "✓ Tickly est à jour : https://$(sed -n 's/^TICKLY_DOMAIN=//p' .env)"
