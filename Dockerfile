# syntax=docker/dockerfile:1
# Image PHP de Tickly : FrankenPHP (Caddy + PHP 8.4) et Typst en version figée.

ARG PHP_VERSION=8.4

# Variante Alpine : paquets installés par apk, sans apt-get. Sur certains Docker
# Desktop anciens, apt-get update échoue dans les images Debian avec « At least
# one invalid signature was encountered » (voir Dépannage dans le README).
FROM dunglas/frankenphp:1-php${PHP_VERSION}-alpine AS base

# Version de Typst figée : le rendu des copies doit être identique d'une
# génération à l'autre. Changer cette version = valider à nouveau la copie.
ARG TYPST_VERSION=0.15.1
# Fourni par BuildKit : amd64 (PC, serveurs) ou arm64 (Mac Apple Silicon)
ARG TARGETARCH

WORKDIR /app

RUN apk add --no-cache \
        acl file gettext git unzip xz curl ca-certificates

RUN install-php-extensions \
        @composer apcu intl opcache pdo_pgsql zip

RUN case "${TARGETARCH:-amd64}" in \
        arm64) TYPST_ARCH=aarch64 ;; \
        *) TYPST_ARCH=x86_64 ;; \
    esac \
    && curl -fsSL "https://github.com/typst/typst/releases/download/v${TYPST_VERSION}/typst-${TYPST_ARCH}-unknown-linux-musl.tar.xz" \
        | tar -xJ -C /tmp \
    && mv "/tmp/typst-${TYPST_ARCH}-unknown-linux-musl/typst" /usr/local/bin/typst \
    && rm -rf /tmp/typst-* \
    && typst --version

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    SERVER_NAME=":80" \
    TYPST_BIN=/usr/local/bin/typst

COPY --link docker/frankenphp/conf.d/app.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY --link docker/frankenphp/Caddyfile /etc/caddy/Caddyfile
COPY --link --chmod=755 docker/frankenphp/docker-entrypoint.sh /usr/local/bin/docker-entrypoint

ENTRYPOINT ["docker-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

# --- Développement : le code est monté depuis l'hôte -------------------------
FROM base AS dev

ENV APP_ENV=dev XDEBUG_MODE=off
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && install-php-extensions xdebug

# --- Dépendances PHP de production (partagées avec la construction des assets) -
FROM base AS vendor

COPY --link composer.* symfony.* ./
# Cache Composer conservé entre deux constructions : seul ce qui a changé est retéléchargé
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress

# --- Assets : Vite compile public/build --------------------------------------
# Les paquets @symfony/ux-* sont livrés par Composer (file:vendor/…), d'où vendor/.
FROM node:22-alpine AS assets

WORKDIR /app
COPY --link package.json package-lock.json .npmrc ./
COPY --link --from=vendor /app/vendor ./vendor
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund
# Seulement ce que Vite lit : une modification du PHP ou des gabarits ne relance pas la
# compilation des assets. Si Vite doit lire un autre dossier, ajoutez-le ici.
COPY --link vite.config.js ./
COPY --link assets ./assets
# Rendu de la copie partagé par Typst et l'aperçu de l'éditeur (PaperPreview.vue)
COPY --link templates/typst/rendu.json ./templates/typst/rendu.json
RUN npm run build

# --- Production : image autonome, derrière Traefik (voir docs/deploiement.md) ---
FROM base AS prod

ENV APP_ENV=prod APP_DEBUG=0
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --link docker/frankenphp/conf.d/prod.ini $PHP_INI_DIR/conf.d/zz-prod.ini
COPY --link --from=vendor /app/vendor ./vendor
COPY --link . ./
COPY --link --from=assets /app/public/build ./public/build
RUN composer dump-autoload --classmap-authoritative --no-dev \
    && composer dump-env prod \
    && composer run-script --no-dev post-install-cmd \
    && chmod +x bin/console \
    && mkdir -p var/copies var/scans var/images var/sessions \
    && sync

# Traefik ne route que vers un conteneur « healthy »
HEALTHCHECK --interval=5s --timeout=3s --start-period=30s --retries=5 \
    CMD curl -fsS -o /dev/null http://127.0.0.1/connexion || exit 1
