# Raccourcis de développement. `make` liste les commandes.
DC = docker compose
PHP = $(DC) exec php

.DEFAULT_GOAL := help
.PHONY: help up down logs sh install build qa cs cs-fix stan test test-js a11y copie

help: ## Liste les commandes
	@grep -E '^[a-z-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

up: ## Démarre la stack (http://localhost:8000)
	$(DC) up -d --build --wait

down: ## Arrête la stack
	$(DC) down --remove-orphans

logs: ## Suit les journaux
	$(DC) logs -f

sh: ## Ouvre un shell dans le conteneur PHP
	$(PHP) sh

install: ## Installe les dépendances PHP et JS
	$(PHP) composer install
	$(DC) run --rm node npm ci

build: ## Compile les assets pour la production (arrêter le serveur Vite avant)
	$(DC) run --rm --no-deps node npm run build

qa: cs stan test test-js ## Lance toutes les vérifications (sauf a11y)

cs: ## Vérifie le style PHP et Twig
	$(PHP) vendor/bin/php-cs-fixer check --diff
	$(PHP) vendor/bin/twig-cs-fixer lint

cs-fix: ## Corrige le style PHP et Twig
	$(PHP) vendor/bin/php-cs-fixer fix
	$(PHP) vendor/bin/twig-cs-fixer fix

stan: ## Analyse statique (PHPStan)
	$(PHP) vendor/bin/phpstan analyse

test: ## Tests PHPUnit
	$(PHP) bin/phpunit

test-js: ## Tests JavaScript (node:test)
	$(DC) run --rm node npm test

a11y: ## Audit axe-core (Playwright installé sur l'hôte)
	BASE_URL=http://localhost:8000 npm run a11y

copie: ## Génère var/copie-exemple.pdf avec Typst
	$(PHP) bin/console app:copie:rendre
