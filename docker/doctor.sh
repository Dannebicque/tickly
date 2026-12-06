#!/bin/sh
# Diagnostic de l'environnement de développement de Tickly : `make doctor`.
# Ne modifie rien : il affiche ce qui va et ce qui coince, avec un remède.

HTTP_PORT="${HTTP_PORT:-6600}"
VITE_PORT="${VITE_PORT:-6601}"
DB_PORT="${DB_PORT:-6602}"
MAILPIT_PORT="${MAILPIT_PORT:-6603}"
problems=0

ok()   { printf '  \033[32m✓\033[0m %s\n' "$1"; }
warn() { printf '  \033[33m!\033[0m %s\n' "$1"; problems=$((problems + 1)); }
info() { printf '    %s\n' "$1"; }
section() { printf '\n\033[1m%s\033[0m\n' "$1"; }

section 'Docker'
if ! command -v docker >/dev/null 2>&1; then
    warn 'Docker est introuvable. Installez Docker Desktop ou Docker Engine.'
    exit 1
fi
if ! docker info >/dev/null 2>&1; then
    warn 'Le démon Docker ne répond pas. Lancez Docker Desktop (ou « sudo systemctl start docker »).'
    exit 1
fi
ok "Docker $(docker version --format '{{.Server.Version}}' 2>/dev/null) ($(docker info --format '{{.OperatingSystem}}, {{.Architecture}}' 2>/dev/null))"
engine=$(docker version --format '{{.Server.Version}}' 2>/dev/null)
platform=$(docker version --format '{{.Server.Platform.Name}}' 2>/dev/null)
[ -n "$platform" ] && info "$platform"
if [ "${engine%%.*}" -lt 25 ] 2>/dev/null; then
    warn "Docker Engine $engine date d'avant 2024 : mettez Docker Desktop à jour (son filtre seccomp peut bloquer des outils récents, dont apt)."
fi
if docker compose version >/dev/null 2>&1; then
    ok "$(docker compose version)"
else
    warn 'Docker Compose v2 manque (commande « docker compose »).'
fi

section 'Horloge (comparée en UTC : le fuseau horaire ne compte pas)'
# Une horloge décalée (hôte ou machine virtuelle de Docker) fait échouer
# apt-get update avec « At least one invalid signature was encountered ».
host_ts=$(date -u +%s)
container_ts=$(docker run --rm alpine:3 date -u +%s 2>/dev/null)
info "Hôte      : $(date -u '+%Y-%m-%d %H:%M:%S') UTC (heure locale : $(date '+%H:%M %Z'))"
if [ -n "$container_ts" ]; then
    info "Conteneur : $(docker run --rm alpine:3 date -u '+%Y-%m-%d %H:%M:%S' 2>/dev/null) UTC"
    drift=$((container_ts - host_ts))
    [ "$drift" -lt 0 ] && drift=$((-drift))
    if [ "$drift" -gt 30 ]; then
        warn "Les conteneurs ont ${drift} s d'écart avec l'hôte : redémarrez Docker Desktop pour resynchroniser sa machine virtuelle."
    else
        ok "Horloge des conteneurs alignée sur l'hôte (écart ${drift} s)"
    fi
else
    warn 'Impossible de lancer un conteneur alpine (réseau ou Docker Hub inaccessible ?).'
fi
# Heure de l'hôte comparée à celle d'un serveur web (en-tête Date, toujours en UTC)
web_date=$(curl -sI --max-time 5 https://deb.debian.org 2>/dev/null | tr -d '\r' | sed -n 's/^[Dd]ate: //p' | tail -n 1)
if [ -n "$web_date" ]; then
    web_ts=$(date -u -d "$web_date" +%s 2>/dev/null || date -u -j -f '%a, %d %b %Y %H:%M:%S GMT' "$web_date" +%s 2>/dev/null)
    if [ -n "$web_ts" ]; then
        drift=$((web_ts - host_ts))
        [ "$drift" -lt 0 ] && drift=$((-drift))
        if [ "$drift" -gt 30 ]; then
            warn "L'horloge de la machine a ${drift} s d'écart avec l'heure réelle (UTC $web_date). Activez le réglage automatique de l'heure, puis redémarrez Docker."
        else
            ok "Horloge de la machine à l'heure (écart ${drift} s avec deb.debian.org)"
        fi
    fi
fi

section 'Disque de Docker'
# Un disque plein donne « No space left on device » (Postgres ne démarre pas)
# et aussi « At least one invalid signature was encountered » au build.
free_kb=$(docker run --rm alpine:3 df -Pk / 2>/dev/null | awk 'NR == 2 {print $4}')
if [ -n "$free_kb" ]; then
    free_mb=$((free_kb / 1024))
    if [ "$free_mb" -lt 3072 ]; then
        warn "Disque de Docker presque plein : ${free_mb} Mo libres. Libérez de la place (ci-dessous) ou agrandissez le disque virtuel (Docker Desktop › Settings › Resources › Advanced)."
    else
        ok "Espace libre pour Docker : $((free_mb / 1024)) Go"
    fi
fi
docker system df 2>/dev/null | sed 's/^/    /'
info 'Pour libérer de la place : docker builder prune -af && docker image prune -af'
info 'Volumes orphelins (lisez la liste avant de confirmer) : docker volume prune'

section 'Gestionnaires de paquets dans un conteneur'
if docker run --rm alpine:3 apk update >/dev/null 2>&1; then
    ok 'apk update fonctionne (Alpine, base de l’image PHP)'
else
    warn 'apk update échoue dans un conteneur Alpine : voir réseau, horloge et disque.'
fi
# Diagnostic de l'erreur apt « At least one invalid signature was encountered »
if docker run --rm debian:bookworm-slim apt-get update -qq >/dev/null 2>&1; then
    ok 'apt-get update fonctionne (Debian)'
elif docker run --rm --security-opt seccomp=unconfined debian:bookworm-slim apt-get update -qq >/dev/null 2>&1; then
    warn 'apt-get update échoue sauf sans seccomp : Docker est trop ancien pour les images Debian récentes. Mettez Docker Desktop à jour.'
else
    warn 'apt-get update échoue dans un conteneur Debian : voir horloge et disque ci-dessus.'
fi

section 'Réseau'
for url in https://deb.debian.org https://github.com https://registry.npmjs.org https://repo.packagist.org; do
    if curl -sfI --max-time 5 -o /dev/null "$url"; then
        ok "$url"
    else
        warn "$url inaccessible (proxy, pare-feu ?)"
    fi
done

section 'Ports'
for port in "$HTTP_PORT" "$VITE_PORT" "$DB_PORT" "$MAILPIT_PORT"; do
    owner=$(docker ps --format '{{.Names}} {{.Ports}}' | grep -E "[:.]$port->" | cut -d' ' -f1 | head -n 1)
    if [ -n "$owner" ]; then
        case "$owner" in
            tickly-*) ok "Port $port utilisé par Tickly ($owner)" ;;
            *) warn "Port $port pris par le conteneur $owner d'un autre projet : arrêtez-le ou changez le port dans .env.local." ;;
        esac
    elif command -v lsof >/dev/null 2>&1 && lsof -nP -iTCP:"$port" -sTCP:LISTEN >/dev/null 2>&1; then
        warn "Port $port pris par $(lsof -nP -iTCP:"$port" -sTCP:LISTEN 2>/dev/null | awk 'NR == 2 {print $1}') : changez-le dans .env.local."
    elif command -v nc >/dev/null 2>&1 && nc -z 127.0.0.1 "$port" 2>/dev/null; then
        warn "Port $port déjà pris par un autre programme : changez-le dans .env.local."
    else
        ok "Port $port libre"
    fi
done

section 'Stack Tickly'
docker compose ps --format '{{.Service}} : {{.State}} {{.Health}}' 2>/dev/null | sed 's/^/    /'
if curl -sf --max-time 5 -o /dev/null "http://localhost:$HTTP_PORT/epreuves"; then
    ok "http://localhost:$HTTP_PORT répond"
else
    info "http://localhost:$HTTP_PORT ne répond pas (stack arrêtée ? make up)"
fi

printf '\n'
if [ "$problems" -eq 0 ]; then
    printf '\033[32mAucun problème détecté.\033[0m\n'
else
    printf '\033[33m%s point(s) à regarder.\033[0m Voir aussi la section Dépannage du README.\n' "$problems"
fi
