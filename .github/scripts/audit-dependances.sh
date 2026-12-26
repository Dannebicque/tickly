#!/bin/sh
# Cherche les failles connues dans les versions figées (composer.lock, package-lock.json,
# scanner/requirements.txt), sans rien installer. Utilisé par la CI (dependances.yaml) et par `make audit NO_DOCKER=1` ;
# `make audit` lance les mêmes contrôles dans les conteneurs : changez les deux ensemble.
#
#   sh .github/scripts/audit-dependances.sh [rapport.md]
#
# Sortie : 0 rien à signaler, 1 failles trouvées, 2 contrôle impossible (réseau, outil absent).
# AUDIT_LEVEL : gravité minimale pour Composer et npm (low, moderate, high, critical), moderate par défaut.
# pip-audit ne connaît pas les gravités : toute faille y est signalée.
set -u

report=${1:-/dev/null}
level=${AUDIT_LEVEL:-moderate}
result=0
output=$(mktemp)
trap 'rm -f "$output"' EXIT
: > "$report"

case $level in
    low) ignored= ;;
    moderate) ignored='--ignore-severity=low' ;;
    high) ignored='--ignore-severity=low --ignore-severity=medium' ;;
    critical) ignored='--ignore-severity=low --ignore-severity=medium --ignore-severity=high' ;;
    *) echo "AUDIT_LEVEL inconnu : $level" >&2; exit 2 ;;
esac

# check NOM MOTIF COMMANDE… : un échec dont la sortie ne contient pas MOTIF n'est pas une faille mais une panne
check() {
    name=$1; pattern=$2; shift 2
    printf '\n== %s ==\n' "$name"
    if "$@" > "$output" 2>&1; then
        cat "$output"
        return
    fi
    cat "$output"
    if grep -Eq "$pattern" "$output"; then
        [ "$result" -eq 2 ] || result=1
        title="### $name"
    else
        result=2
        title="### $name : contrôle impossible"
    fi
    { printf '%s\n\n```\n' "$title"; shorten; printf '```\n\n'; } >> "$report"
}

# Sortie raccourcie pour l'issue (65 536 caractères au plus) : sans les failles ignorées ni les longues
# listes de versions touchées
shorten() {
    awk '/^Found [0-9]+ ignored /{skip=1} /^Found [0-9]+ security /{skip=0} !skip' "$output" \
        | grep -vE '^(CVE|Affected versions|Reported at): ' | head -c 18000
    echo
}

# shellcheck disable=SC2086
check 'PHP (Composer)' 'security vulnerability advisor(y|ies) affecting' \
    composer audit --locked --abandoned=ignore --no-interaction --no-ansi --format=plain $ignored
check 'JavaScript (npm)' '^[0-9]+ .*vulnerabilit(y|ies)' \
    npm audit --package-lock-only --audit-level="$level"
check 'Lecture des scans (pip)' 'Found [0-9]+ known vulnerabilit' \
    pip-audit --progress-spinner off -r scanner/requirements.txt

case $result in
    0) state=aucune; echo; echo 'Aucune faille connue à partir de la gravité demandée.' ;;
    1) state=failles ;;
    *) state=panne ;;
esac
[ -z "${GITHUB_OUTPUT:-}" ] || echo "resultat=$state" >> "$GITHUB_OUTPUT"
exit "$result"
