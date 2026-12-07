#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then
	# Premier démarrage en dev : installer les dépendances PHP
	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		composer install --prefer-dist --no-progress --no-interaction
	fi

	setfacl -R -m u:www-data:rwX -m u:"$(whoami)":rwX var 2>/dev/null || true
	setfacl -dR -m u:www-data:rwX -m u:"$(whoami)":rwX var 2>/dev/null || true

	# Production : migrations jouées au démarrage par le seul conteneur qui a
	# RUN_MIGRATIONS=1 (php), une fois la base joignable
	if [ "${RUN_MIGRATIONS:-0}" = '1' ]; then
		tries=30
		until php bin/console dbal:run-sql -q 'SELECT 1' >/dev/null 2>&1; do
			tries=$((tries - 1))
			if [ "$tries" -le 0 ]; then
				echo 'Base de données injoignable : vérifiez DATABASE_URL et le réseau.' >&2
				php bin/console dbal:run-sql 'SELECT 1'
				exit 1
			fi
			echo 'En attente de la base de données…'
			sleep 2
		done
		php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
	fi
fi

exec docker-php-entrypoint "$@"
