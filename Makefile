# Raccourcis de développement de Tickly. `make` (ou `make help`) liste les commandes.
#
# Tout passe par Docker Compose par défaut. Avec PHP 8.4, Composer, Node 22 et
# Typst installés sur la machine, ajoutez NO_DOCKER=1 pour lancer les mêmes
# commandes sans conteneur : `make qa NO_DOCKER=1`.

SHELL := /bin/sh
.DEFAULT_GOAL := help

# Docker Compose lit .env ; .env.local (non versionné) peut changer les ports.
DC = docker compose$(if $(wildcard .env.local), --env-file .env --env-file .env.local)

ifeq ($(NO_DOCKER),)
PHP  = $(DC) exec php
NODE = $(DC) run --rm --no-deps node
else
PHP  =
NODE =
endif

CONSOLE  = $(PHP) bin/console
COMPOSER = $(PHP) composer

# Ports publiés (mêmes valeurs par défaut que compose.yaml)
HTTP_PORT ?= $(or $(shell sed -n 's/^HTTP_PORT=//p' .env.local 2>/dev/null),6600)
VITE_PORT ?= $(or $(shell sed -n 's/^VITE_PORT=//p' .env.local 2>/dev/null),6601)
DB_PORT   ?= $(or $(shell sed -n 's/^DB_PORT=//p' .env.local 2>/dev/null),6602)
MAILPIT_PORT ?= $(or $(shell sed -n 's/^MAILPIT_PORT=//p' .env.local 2>/dev/null),6603)
APP_URL   ?= http://localhost:$(HTTP_PORT)

# Compte de démonstration créé par `make db` (développement seulement), utilisé par l'audit a11y
DEMO_EMAIL    ?= demo@tickly.test
DEMO_PASSWORD ?= demonstration-tickly
# Compte vide, pour essayer l'administration (accès offert, suppression) et l'auditer
COLLEAGUE_EMAIL ?= collegue@tickly.test

# Image Playwright alignée sur la version du paquet npm (package-lock.json)
PW_VERSION = $(shell sed -n '/"node_modules\/playwright"/,/"version"/s/.*"version": "\([^"]*\)".*/\1/p' package-lock.json)
PW_IMAGE   = mcr.microsoft.com/playwright:v$(PW_VERSION)-noble

# Arguments libres : make console c="debug:router", make test c="--filter=PagesTest"
c ?=

.PHONY: help install image-prod image-prod-check doctor build up down restart ps logs logs-php logs-scans worker-restart vite sh sh-node \
	console composer npm vendor node_modules audit assets watch db db-reset super-admin \
	test test-php test-js test-scanner cs cs-fix lint stan qa a11y a11y-clavier a11y-host copie ci reset

##@ Premiers pas

help: ## Liste les commandes
	@awk 'BEGIN {FS = ":.*## "} \
		/^##@/ {printf "\n\033[1m%s\033[0m\n", substr($$0, 5); next} \
		/^[a-z0-9-]+:.*## / {printf "  \033[36m%-13s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)
	@printf "\nSans Docker : ajoutez NO_DOCKER=1 (ex. make qa NO_DOCKER=1).\n"

install: .env.local ## Première mise en route : image, conteneurs, dépendances, base
	$(DC) build --pull
	$(DC) up -d --wait
	$(COMPOSER) install --prefer-dist --no-interaction
	$(MAKE) --no-print-directory node_modules db
	@printf "\n\033[32mTickly tourne sur $(APP_URL)\033[0m (le serveur Vite démarre en une minute environ : make vite).\n"

.env.local:
	cp .env.local.dist .env.local
	@echo "→ .env.local créé depuis .env.local.dist (à adapter si besoin)."

image-prod: ## Construit et vérifie l'image de production (avant un déploiement, voir docs/deploiement.md)
	docker build --target prod -t tickly:latest .
	$(MAKE) image-prod-check

image-prod-check: ## Vérifie l'image de production déjà construite : Symfony en prod, assets, Typst
	docker run --rm --entrypoint sh -e APP_SECRET=verification tickly:latest -c \
		'php bin/console about | grep -E "Environment +prod" && test -f public/build/entrypoints.json && typst --version'

doctor: ## Diagnostique l'environnement (Docker, horloge, disque, réseau, ports)
	@HTTP_PORT=$(HTTP_PORT) VITE_PORT=$(VITE_PORT) DB_PORT=$(DB_PORT) MAILPIT_PORT=$(MAILPIT_PORT) sh docker/doctor.sh

##@ Conteneurs

build: ## Reconstruit les images de zéro (--pull --no-cache)
	$(DC) build --pull --no-cache

up: ## Démarre la stack (http://localhost:6600 par défaut)
	@$(DC) up -d --wait || { printf '\n\033[33mLa stack ne démarre pas.\033[0m Voir « docker compose logs database » (ou php, node), make doctor et la section Dépannage du README.\n'; exit 1; }
	@echo "→ $(APP_URL)"

down: ## Arrête la stack
	$(DC) down --remove-orphans

restart: down up ## Redémarre la stack

ps: ## État des conteneurs
	$(DC) ps

logs: ## Suit les journaux de tous les conteneurs
	$(DC) logs -f --tail=100

logs-php: ## Suit les journaux du conteneur PHP
	$(DC) logs -f --tail=100 php

logs-scans: ## Suit la lecture des scans (worker Messenger et service Python)
	$(DC) logs -f --tail=100 worker scanner

worker-restart: ## Relance le worker et le service de lecture (après un changement de code)
	$(DC) restart worker scanner

vite: ## Suit le serveur Vite (rechargement à chaud, port 6601 par défaut)
	$(DC) logs -f --tail=50 node

sh: ## Ouvre un shell dans le conteneur PHP
	$(DC) exec php sh

sh-node: ## Ouvre un shell dans un conteneur Node
	$(DC) run --rm --no-deps node sh

console: ## Console Symfony (c="debug:router")
	$(CONSOLE) $(c)

composer: ## Composer (c="require symfony/mailer")
	$(COMPOSER) $(c)

npm: ## npm (c="outdated")
	$(NODE) npm $(c)

reset: ## Arrête tout et supprime les volumes (base de données comprise)
	$(DC) down --remove-orphans --volumes

##@ Dépendances et assets

vendor: ## Installe les dépendances PHP (composer install)
	$(COMPOSER) install --prefer-dist --no-interaction

audit: ## Cherche les failles connues dans les dépendances PHP, JS et Python
ifeq ($(NO_DOCKER),)
	@status=0; \
	$(COMPOSER) audit --locked --abandoned=ignore --ignore-severity=low || status=1; \
	$(NODE) npm audit --package-lock-only --audit-level=moderate || status=1; \
	docker run --rm -v "$(CURDIR)/scanner":/scanner:ro python:3.13-slim sh -c \
		'pip install --quiet --root-user-action=ignore pip-audit && pip-audit --progress-spinner off -r /scanner/requirements.txt' || status=1; \
	exit $$status
else
	sh .github/scripts/audit-dependances.sh
endif

# Les paquets @symfony/ux-* viennent de vendor/ : composer avant npm.
node_modules: ## Installe les dépendances JS (npm ci)
	$(NODE) npm ci --no-audit --no-fund

assets: ## Compile les assets dans public/build (arrête le serveur Vite)
ifeq ($(NO_DOCKER),)
	-$(DC) stop node
endif
	$(NODE) npm run build
	@echo "→ make up relance le serveur Vite."

watch: ## Compile les assets à chaque modification, sans serveur Vite
	$(NODE) npm run watch

# Les tests fonctionnels lisent public/build/entrypoints.json
public/build/entrypoints.json:
	$(MAKE) --no-print-directory assets

##@ Base de données

db: ## Crée la base, joue les migrations, crée et remplit le compte de démonstration (super-admin), plus un compte collègue vide
	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration
	$(CONSOLE) app:compte:creer $(DEMO_EMAIL) --nom="Compte de démonstration" --mot-de-passe="$(DEMO_PASSWORD)" --si-absent
	$(CONSOLE) app:demo:charger $(DEMO_EMAIL)
	$(CONSOLE) app:admin:promouvoir $(DEMO_EMAIL)
	$(CONSOLE) app:compte:creer $(COLLEAGUE_EMAIL) --nom="Collègue de démonstration" --mot-de-passe="$(DEMO_PASSWORD)" --si-absent

e-mails-essai: ## Envoie un exemplaire de chaque e-mail : make e-mails-essai EMAIL=vous@exemple.fr (Mailpit en développement)
	@test -n "$(EMAIL)" || (echo "Indiquez l'adresse : make e-mails-essai EMAIL=vous@exemple.fr" && exit 1)
	$(CONSOLE) app:e-mails:essai $(EMAIL)

super-admin: ## Donne le rôle super-admin à un compte : make super-admin EMAIL=prenom.nom@exemple.fr
	@test -n "$(EMAIL)" || (echo "Indiquez le compte : make super-admin EMAIL=prenom.nom@exemple.fr" && exit 1)
	$(CONSOLE) app:admin:promouvoir $(EMAIL)

db-reset: ## Supprime et recrée la base
	$(CONSOLE) doctrine:database:drop --force --if-exists
	$(MAKE) --no-print-directory db

##@ Tests et qualité

test: test-php test-js ## Tous les tests (PHP et JS)

test-php: public/build/entrypoints.json ## Tests PHPUnit (c="--filter=PagesTest")
	$(PHP) bin/phpunit $(c)

test-js: ## Tests JavaScript (node:test)
	$(NODE) npm test

test-scanner: ## Tests de lecture des scans (Python 3.13 + scanner/requirements.txt sur la machine, Typst)
	cd scanner && python3 -m pytest

cs: ## Vérifie le style PHP et Twig
	$(PHP) vendor/bin/php-cs-fixer check --diff --show-progress=none
	$(PHP) vendor/bin/twig-cs-fixer lint

cs-fix: ## Corrige le style PHP et Twig
	$(PHP) vendor/bin/php-cs-fixer fix
	$(PHP) vendor/bin/twig-cs-fixer fix

lint: ## Vérifie Twig, YAML et le conteneur Symfony
	$(CONSOLE) lint:twig templates
	$(CONSOLE) lint:yaml config --parse-tags
	$(CONSOLE) lint:container

stan: ## Analyse statique (PHPStan)
	$(CONSOLE) cache:warmup --env=dev
	$(PHP) vendor/bin/phpstan analyse --no-progress

qa: cs lint stan test ## Vérifications de la CI : style, lint, PHPStan, tests

a11y: ## Audit axe-core puis tests au clavier de la stack lancée (Playwright en Docker)
	docker run --rm --network host --ipc host -v "$(CURDIR)":/app -w /app \
		-e BASE_URL=$(APP_URL) -e A11Y_EMAIL=$(DEMO_EMAIL) -e A11Y_PASSWORD=$(DEMO_PASSWORD) \
		$(PW_IMAGE) sh -c 'node tests/a11y/audit.mjs && node tests/a11y/clavier.mjs'

a11y-clavier: ## Tests au clavier seuls (c="onglets" pour ceux dont le nom contient ce mot)
	docker run --rm --network host --ipc host -v "$(CURDIR)":/app -w /app \
		-e BASE_URL=$(APP_URL) -e A11Y_EMAIL=$(DEMO_EMAIL) -e A11Y_PASSWORD=$(DEMO_PASSWORD) \
		$(PW_IMAGE) node tests/a11y/clavier.mjs $(c)

a11y-host: ## Même audit et mêmes tests avec Node et Playwright installés sur la machine
	BASE_URL=$(APP_URL) A11Y_EMAIL=$(DEMO_EMAIL) A11Y_PASSWORD=$(DEMO_PASSWORD) npm run a11y
	BASE_URL=$(APP_URL) A11Y_EMAIL=$(DEMO_EMAIL) A11Y_PASSWORD=$(DEMO_PASSWORD) npm run a11y:clavier

copie: ## Génère avec Typst var/copie-exemple.pdf (maquette) et var/copies-exemple.pdf (épreuve d'exemple)
	$(CONSOLE) app:copie:rendre
	$(CONSOLE) app:copie:rendre var/copies-exemple.pdf --gabarit=epreuve.typ

ci: qa a11y copie test-scanner ## Tout ce que vérifie la CI (stack lancée)
	$(DC) config --quiet
	@printf "\n\033[32mTout est vert.\033[0m\n"
