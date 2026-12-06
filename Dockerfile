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

# --- Production : à finaliser avec l'hébergement -------------------------------
FROM base AS prod

ENV APP_ENV=prod
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --link composer.* symfony.* ./
RUN composer install --no-cache --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress
COPY --link . ./
RUN composer dump-autoload --classmap-authoritative --no-dev \
    && composer dump-env prod \
    && composer run-script --no-dev post-install-cmd \
    && chmod +x bin/console && sync
