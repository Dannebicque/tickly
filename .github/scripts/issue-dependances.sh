#!/bin/sh
# Une seule issue ouverte à la fois pour les dépendances vulnérables : créée à la première faille,
# commentée quand la liste change, fermée quand il n'y en a plus. Lancé par dependances.yaml.
#
#   sh .github/scripts/issue-dependances.sh rapport.md failles|aucune|panne
set -eu

report=$1
state=${2:-panne}
label=dependances-vulnerables
title='Dépendances vulnérables'

# Contrôle impossible : le workflow est déjà en échec, on ne conclut rien
if [ "$state" = panne ]; then
    echo 'Contrôle incomplet : issue laissée telle quelle.'
    exit 0
fi

number=$(gh issue list --state open --label "$label" --limit 1 --json number --jq '.[0].number // empty')

if [ "$state" = aucune ]; then
    if [ -n "$number" ]; then
        gh issue close "$number" --comment 'Plus aucune faille connue dans les versions actuelles.'
    fi
    exit 0
fi

body=$(mktemp)
trap 'rm -f "$body" "$body.old"' EXIT
{
    echo 'Des versions figées dans le dépôt ont des failles connues. Mettez-les à jour, puis reconstruisez l'"'"'image en production (`./deploy.sh`).'
    echo
    cat "$report"
    echo 'Contrôle quotidien de `.github/workflows/dependances.yaml`, à relancer sur votre machine avec `make audit`. Cette issue se ferme seule une fois les failles corrigées.'
} > "$body"

if [ -z "$number" ]; then
    gh label create "$label" --color B60205 --description 'Failles connues dans les dépendances' --force
    # L'assignation envoie un e-mail ; impossible si le dépôt appartient à une organisation
    gh issue create --title "$title" --label "$label" --body-file "$body" --assignee "${GITHUB_REPOSITORY_OWNER:-}" \
        || gh issue create --title "$title" --label "$label" --body-file "$body"
    exit 0
fi

gh issue view "$number" --json body --jq .body | tr -d '\r' > "$body.old"
if ! diff -qBZ "$body.old" "$body" > /dev/null; then
    gh issue edit "$number" --body-file "$body"
    gh issue comment "$number" --body 'La liste des failles a changé : voir la description à jour.'
fi
