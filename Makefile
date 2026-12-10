# ── HAM Radio Club Award Manager — Makefile ───────────────────────────────
#
# All commands run inside Docker. Never run PHP/Composer on the host.
# (There is no npm/Vite build step — frontend assets load from CDN. See CLAUDE.md.)
# CDN JS/CSS are pinned with SRI hashes in src/config/cdn.json (make cdn-pin, host python3 + curl).
#
# Every target below also carries an inline `## ` doc comment; run
# `make help` (or just `make`, the default goal) to print an always-current,
# auto-generated list straight from those comments.
#
# SETUP
#   make init              Copy .env.example to .env (first-time only)
#   make up                Build (if needed) + start all containers, tail app logs
#   make down              Stop all containers
#   make build             Build Docker images (incremental)
#   make rebuild           Force-rebuild all Docker images (no cache)
#   make restart           Restart the app container only
#   make fresh             Destroy containers + volumes, start from scratch
#   make cdn-pin           Pin CDN JS/CSS to newest version in range + SRI (runs on up/build)
#   make cdn-check         Show pending CDN pin changes without writing
#
# LOGS
#   make logs              Tail all container logs
#   make logs-app          Tail PHP-FPM logs only
#   make logs-nginx        Tail nginx logs only
#
# SHELL ACCESS
#   make shell             Bash in app container (www-data)
#   make shell-root        Bash in app container (root)
#   make db-shell          MySQL CLI
#
# LARAVEL
#   make artisan CMD="…"   Run any artisan command
#   make migrate           Run pending migrations
#   make migrate-fresh     Drop all tables + re-migrate
#   make migrate-fresh-seed  Fresh migrate + seed
#   make seed              Run seeders only
#   make seed-large        Seed a realistic 4-week special event (SEED_QSOS=N to override QSO count, default 6000)
#   make dev-reset         Wipe DB and create a single admin user (HB9ADM / Admin1234!) — clean slate for dev
#   make adif              Fresh DB + diploma test QSOs (CALL=<callsign> COUNT=<n>, defaults HB9XYZ / 200)
#   make tinker            Laravel REPL
#   make cache-clear       Clear all caches (optimize:clear)
#   make route-list        List registered routes
#
# COMPOSER
#   make composer CMD="…"  Run any composer command
#   make composer-install  Install all Composer dependencies
#   make update           Bump Laravel to the latest minor/patch in the ^13.0 range
#
# TESTING
#   make test-db           Create the test database (run once; also called automatically by the test targets below)
#   make sync-test-db      Copy the main app DB into the test DB
#   make test-db-backup    Snapshot the current test DB so test runs can restore it afterward
#   make test-db-restore   Restore the snapshotted test DB after a test run
#   make test-db-schema    Ensure the test DB schema exists (used before dataset generation or tests)
#   make cty-fetch         Download the latest Big CTY.dat and rebuild DxccLookupService::PREFIXES
#   make test-dataset      Build a non-destructive aggregate diploma test dataset for all configured events
#   make test              Run all PHPUnit tests and restore the test DB snapshot afterward
#   make test-unit         Run unit tests only and restore the test DB snapshot afterward
#   make test-full         Run unit tests, then feature/integration tests, and restore the test DB snapshot afterward
#   make test-filter FILTER=ClassName  Run a filtered subset against the test DB (safe alternative to make artisan CMD="test ...")
#   make clean-data        Wipe all data from the test DB and recreate an empty schema
#
# FONTS
#   make font NAME=path/to/font.ttf
#                          Convert a TTF or OTF font to FPDF format (.php + .z).
#                          Runs inside the app container (no host tools needed),
#                          copies the result to src/storage/app/uploads/fonts/,
#                          and auto-commits both files to the current git branch.
#                          Font files are committed to git so they ship with the
#                          app and avoid proc_open issues on shared hosting.
#
# RELEASE & DEPLOY
#   make tag           Bump the PATCH component of APP_VERSION (e.g. 1.0.2 → 1.0.3),
#                          merge develop into main, commit versions.env, create a git
#                          tag (e.g. v1.0.3), push main + tag to origin, then switch
#                          back to develop. main is NOT merged back into develop: the
#                          release commit only touches versions.env, and merging it into
#                          local develop (without pushing) made develop diverge from
#                          origin/develop after every release. develop's APP_VERSION
#                          lags behind; the next bump reads it from main.
#                          Pushing the tag triggers the GitHub Actions pipeline
#                          which builds the webapp Docker image and pushes it
#                          to GHCR. No FTP deploy happens from CI.
#
#   make tag BUMP=minor  Same as above but bumps the MINOR component and resets
#                            PATCH to 0 (e.g. 1.0.2 → 1.1.0).
#
#   make tag BUMP=major  Same as above but bumps the MAJOR component and resets
#                            MINOR and PATCH to 0 (e.g. 1.0.2 → 2.0.0).
#
#
#   make deploy            Deploy the current src/ directory to the Plesk server via
#                          FTP (production). Runs composer install --no-dev inside an
#                          ephemeral php:cli container. Credentials are read from
#                          deploy.env (copy from deploy.env.example). Uses src/.env.production.
#                          APP_VERSION and APP_BUILD_DATE are injected into the
#                          server .env so the footer shows the correct version.
#
#   make deploy TAG=v1.0.3 Same as above but also sets APP_VERSION=v1.0.3 in the
#                          server .env, regardless of what versions.env contains.
#                          Use this to deploy a specific release by its tag name.
#
#   make deploy DEPLOY_ENV=staging.env
#                          Use an alternate credentials file instead of deploy.env.
#                          Useful for deploying to different environments (staging,
#                          production) with separate FTP credentials.
#
#   make deploy-t1         Deploy the current src/ directory to the T1 staging
#                          subdomain (t1-awards.hb9vc.ch) via FTP. Credentials are
#                          read from deploy-t1.env (copy from deploy-t1.env.example).
#                          Uses src/.env.t1 for the server .env.
#
#   make deploy-t1 TAG=v1.0.3
#                          Same as deploy-t1 but sets APP_VERSION=v1.0.3 in the
#                          server .env.
#
# HELP
#   make help              Print this same target list, generated from the
#                          `## ` doc comment on each target (always in sync).
#
# ─────────────────────────────────────────────────────────────────────────

.PHONY: init build rebuild up down restart cdn-pin cdn-check logs logs-app logs-nginx shell shell-root db-shell \
        artisan migrate migrate-fresh migrate-fresh-seed seed seed-large dev-reset adif tinker \
        cache-clear route-list composer composer-install update \
        test-db sync-test-db test-db-backup test-db-restore test-db-schema cty-fetch test-dataset \
        test test-unit test-full test-filter clean-data font precheck tag deploy deploy-t1 smoke-t1 smoke-prod fresh help

# Load stack versions from versions.env
include versions.env
export

COMPOSE = docker compose --env-file versions.env $(shell [ -f .env ] && echo "--env-file .env")
GENERATED_TEST_DATASET = /var/www/html/storage/app/test-runs/all-events-dataset.json
MAIN_DB_NAME ?= hb9vc_logbook
TEST_DB_NAME = hb9vc_logbook_test
TEST_DB_SNAPSHOT = /tmp/$(TEST_DB_NAME)-snapshot.sql
TEST_ENV = env APP_ENV=testing DB_CONNECTION=mysql DB_HOST=db DB_DATABASE=$(TEST_DB_NAME) DB_USERNAME=laravel DB_PASSWORD=secret

# ── Setup ─────────────────────────────────────────────────────────────────────
init: ## First-time setup: copy .env.example → .env
	@if [ ! -f .env ]; then cp .env.example .env; echo "Created .env — review and adjust values."; \
	else echo ".env already exists, skipping."; fi

# ── Lifecycle ─────────────────────────────────────────────────────────────────
build: cdn-pin ## Build all Docker images (incremental)
	$(COMPOSE) build

rebuild: cdn-pin ## Force-rebuild all Docker images (no cache)
	$(COMPOSE) build --no-cache

up: cdn-pin ## Build (if needed) + start all services
	$(COMPOSE) up -d --build
	@echo ""
	@echo "  App:        http://localhost:8090"
	@echo "  phpMyAdmin: http://localhost:8091"
	@echo ""
	@echo "Tailing logs (Ctrl+C to stop watching)..."
	$(COMPOSE) logs -f app

down: ## Stop all services
	$(COMPOSE) down

restart: ## Restart app container only
	$(COMPOSE) restart app

cdn-pin: ## Pin CDN assets (Alpine, flatpickr, Chart.js, htmx) to the newest version in range + SRI hash (src/config/cdn.json)
	@python3 -I scripts/cdn-pin.py

cdn-check: ## Show which CDN pins would change, without writing
	@python3 -I scripts/cdn-pin.py --check

# ── Logs ──────────────────────────────────────────────────────────────────────
logs: ## Tail all container logs
	$(COMPOSE) logs -f

logs-app: ## Tail app (PHP-FPM) logs only
	$(COMPOSE) logs -f app

logs-nginx: ## Tail nginx logs only
	$(COMPOSE) logs -f nginx

# ── Shell access ──────────────────────────────────────────────────────────────
shell: ## Open shell in app container (as www-data)
	$(COMPOSE) exec app bash

shell-root: ## Open root shell in app container
	$(COMPOSE) exec -u root app bash

db-shell: ## Open MySQL shell
	$(COMPOSE) exec db mysql -u laravel -psecret hb9vc_logbook

# ── Laravel artisan ───────────────────────────────────────────────────────────
artisan: ## Run artisan command: make artisan CMD="route:list"
	$(COMPOSE) exec app php artisan $(CMD)

migrate: ## Run pending migrations
	$(COMPOSE) exec app php artisan migrate

migrate-fresh: ## Drop all tables and re-run all migrations
	$(COMPOSE) exec app php artisan migrate:fresh

migrate-fresh-seed: ## Fresh migrations + seeders
	$(COMPOSE) exec app php artisan migrate:fresh --seed

seed: ## Run database seeders
	$(COMPOSE) exec app php artisan db:seed

SEED_QSOS ?= 6000
seed-large: ## Seed a realistic 4-week special event (use SEED_QSOS=N to override QSO count)
	$(COMPOSE) exec -e SEED_QSOS=$(SEED_QSOS) app php artisan db:seed --class=LargeEventSeeder

dev-reset: ## Wipe DB and create a single admin user (HB9ADM / Admin1234!) — clean slate for dev
	$(COMPOSE) exec app php artisan migrate:fresh
	$(COMPOSE) exec app php artisan db:seed --class=DevAdminSeeder

CALL  ?= HB9XYZ
COUNT ?= 200
adif: ## Fresh DB + diploma test QSOs (use CALL=<callsign> COUNT=<n>)
	$(COMPOSE) exec app php artisan adif:generate $(CALL) $(COUNT)

tinker: ## Open Laravel Tinker REPL
	$(COMPOSE) exec app php artisan tinker

cache-clear: ## Clear all caches
	$(COMPOSE) exec app php artisan optimize:clear

route-list: ## List all registered routes
	$(COMPOSE) exec app php artisan route:list

# ── Composer ──────────────────────────────────────────────────────────────────
composer: ## Run composer command: make composer CMD="require vendor/package"
	$(COMPOSE) exec app composer $(CMD)

composer-install: ## Install all Composer dependencies
	$(COMPOSE) exec app composer install

update: ## Bump Laravel to the latest minor/patch version allowed by the ^13.0 constraint (stays on 13.x)
	$(COMPOSE) exec app composer update laravel/framework --with-dependencies --no-interaction --no-ansi
	@echo ""
	@echo "Updated — review the new version in src/composer.lock and commit it before deploying."


# ── Testing ───────────────────────────────────────────────────────────────────
test-db: ## Create the hb9vc_logbook_test database (run once after make up)
	$(COMPOSE) exec db mysql -uroot -prootsecret -e \
		"CREATE DATABASE IF NOT EXISTS $(TEST_DB_NAME); \
		 GRANT ALL ON $(TEST_DB_NAME).* TO 'laravel'@'%'; \
		 FLUSH PRIVILEGES;"
	@echo "Test database ready."

sync-test-db: test-db ## Copy the main app DB into the test DB
	@echo "--- Syncing $(MAIN_DB_NAME) -> $(TEST_DB_NAME) ---"
	$(COMPOSE) exec db mysql -uroot -prootsecret -e \
		"DROP DATABASE IF EXISTS $(TEST_DB_NAME); \
		 CREATE DATABASE $(TEST_DB_NAME); \
		 GRANT ALL ON $(TEST_DB_NAME).* TO 'laravel'@'%'; \
		 FLUSH PRIVILEGES;"
	$(COMPOSE) exec -T db sh -lc 'mysqldump -uroot -prootsecret --single-transaction --routines --triggers $(MAIN_DB_NAME) | mysql -uroot -prootsecret $(TEST_DB_NAME)'
	@echo "Test database synced from $(MAIN_DB_NAME)."

test-db-backup: test-db ## Snapshot the current test DB so test runs can restore it afterward
	@echo "--- Backing up test database ($(TEST_DB_NAME)) ---"
	$(COMPOSE) exec -T db sh -lc 'mysqldump -uroot -prootsecret --databases $(TEST_DB_NAME) > $(TEST_DB_SNAPSHOT)'

test-db-restore: test-db ## Restore the snapped test DB after a test run
	@echo "--- Restoring test database ($(TEST_DB_NAME)) ---"
	$(COMPOSE) exec -T db sh -lc 'if [ -f $(TEST_DB_SNAPSHOT) ]; then mysql -uroot -prootsecret < $(TEST_DB_SNAPSHOT); fi'

test-db-schema: test-db ## Ensure the test DB schema exists before dataset generation or tests
	@echo "--- Ensuring test database schema ($(TEST_DB_NAME)) exists ---"
	$(COMPOSE) exec app $(TEST_ENV) php artisan migrate --force

cty-fetch: ## Download latest Big CTY.dat and rebuild DxccLookupService::PREFIXES
	@echo "--- Fetching latest Big CTY.dat ---"
	@mkdir -p src/tests/fixtures
	@LATEST_URL=$$(curl -s --max-time 10 https://www.country-files.com/category/big-cty/ \
		| grep -oE 'https://www\.country-files\.com/bigcty/download/[0-9]+/bigcty-[0-9]+\.zip' \
		| sort | tail -1) && \
	if [ -z "$$LATEST_URL" ]; then \
		echo "  Warning: could not resolve latest CTY.dat URL — using existing fixture if present."; \
	else \
		echo "  Downloading $$LATEST_URL ..." && \
		curl -sL --max-time 30 "$$LATEST_URL" -o /tmp/bigcty.zip && \
		mkdir -p /tmp/bigcty_extract && \
		unzip -o -q /tmp/bigcty.zip -d /tmp/bigcty_extract && \
		find /tmp/bigcty_extract -iname 'cty.dat' | head -1 | xargs -I{} cp {} src/tests/fixtures/cty.dat && \
		awk '{ sub(/\r$$/, ""); print }' src/tests/fixtures/cty.dat > src/tests/fixtures/cty.dat.tmp && \
		mv src/tests/fixtures/cty.dat.tmp src/tests/fixtures/cty.dat && \
		rm -rf /tmp/bigcty_extract /tmp/bigcty.zip && \
		echo "  CTY.dat saved to src/tests/fixtures/cty.dat"; \
	fi
	@echo "--- Rebuilding DxccLookupService::PREFIXES from CTY.dat ---"
	$(COMPOSE) exec app php artisan dxcc:build-table

test-dataset: ## Build a non-destructive aggregate diploma test dataset for all configured events
	@echo "--- Building generated diploma test dataset from configured events ---"
	$(COMPOSE) exec app $(TEST_ENV) php artisan event-tests:build-dataset --output=all-events-dataset.json

test: test-db cty-fetch ## Run PHPUnit tests and restore the test DB afterward
	@set -e; \
	$(MAKE) --no-print-directory test-db-backup; \
	$(MAKE) --no-print-directory test-db-schema; \
	$(MAKE) --no-print-directory test-dataset; \
	status=0; \
	$(COMPOSE) exec app $(TEST_ENV) HAMRADIO_TEST_DATASET=$(GENERATED_TEST_DATASET) php artisan test || status=$$?; \
	$(MAKE) --no-print-directory test-db-restore; \
	exit $$status

test-unit: test-db cty-fetch ## Run unit tests only and restore the test DB afterward
	@set -e; \
	$(MAKE) --no-print-directory test-db-backup; \
	$(MAKE) --no-print-directory test-db-schema; \
	$(MAKE) --no-print-directory test-dataset; \
	status=0; \
	$(COMPOSE) exec app $(TEST_ENV) HAMRADIO_TEST_DATASET=$(GENERATED_TEST_DATASET) php artisan test --testsuite=Unit || status=$$?; \
	$(MAKE) --no-print-directory test-db-restore; \
	exit $$status

test-full: test-db cty-fetch ## Run unit + feature tests and restore the test DB afterward
	@set -e; \
	$(MAKE) --no-print-directory test-db-backup; \
	$(MAKE) --no-print-directory test-db-schema; \
	$(MAKE) --no-print-directory test-dataset; \
	status=0; \
	echo "--- Running unit tests ---"; \
	$(COMPOSE) exec app $(TEST_ENV) HAMRADIO_TEST_DATASET=$(GENERATED_TEST_DATASET) php artisan test --testsuite=Unit || status=$$?; \
	if [ $$status -eq 0 ]; then \
		echo ""; \
		echo "--- Running feature/integration tests ---"; \
		$(COMPOSE) exec app $(TEST_ENV) HAMRADIO_TEST_DATASET=$(GENERATED_TEST_DATASET) php artisan test --testsuite=Feature || status=$$?; \
	fi; \
	$(MAKE) --no-print-directory test-db-restore; \
	exit $$status

test-filter: test-db ## Run a filtered subset of tests against the test DB: make test-filter FILTER=ClassName::method
ifndef FILTER
	$(error FILTER is required — usage: make test-filter FILTER=ClassName)
endif
	@set -e; \
	$(MAKE) --no-print-directory test-db-backup; \
	$(MAKE) --no-print-directory test-db-schema; \
	status=0; \
	$(COMPOSE) exec app $(TEST_ENV) php artisan test --filter=$(FILTER) || status=$$?; \
	$(MAKE) --no-print-directory test-db-restore; \
	exit $$status

clean-data: test-db ## Wipe all data from the test DB and recreate an empty schema
	@echo "--- Rebuilding empty test database schema ($(TEST_DB_NAME)) ---"
	$(COMPOSE) exec app $(TEST_ENV) php artisan migrate:fresh --force

# ── Fonts ─────────────────────────────────────────────────────────────────────
NAME ?=

font: ## Convert a TTF/OTF to FPDF format. Usage: make font NAME=myfont.ttf
	@if [ -z "$(NAME)" ]; then echo "Usage: make font NAME=myfont.ttf"; exit 1; fi
	@if [ ! -f "$(NAME)" ]; then echo "Error: file '$(NAME)' not found."; exit 1; fi
	@SLUG=$$(basename "$(NAME)" | sed 's/\.[^.]*$$//' | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9') && \
	EXT=$$(echo "$(NAME)" | sed 's/.*\.//') && \
	FONTS_DIR="$(PWD)/src/storage/app/uploads/fonts" && \
	mkdir -p "$$FONTS_DIR" && \
	echo "--- Converting $$SLUG.$$EXT to FPDF format ---" && \
	$(COMPOSE) exec app bash -c " \
		mkdir -p /tmp/fontconv && \
		cp /var/www/html/storage/app/uploads/fonts/$$SLUG.$$EXT /tmp/fontconv/ 2>/dev/null || true && \
		cp $(NAME) /tmp/fontconv/$$SLUG.$$EXT 2>/dev/null || true && \
		cd /tmp/fontconv && \
		php /var/www/html/vendor/setasign/fpdf/makefont/makefont.php $$SLUG.$$EXT \
	" && \
	docker compose cp app:/tmp/fontconv/$$SLUG.php "$$FONTS_DIR/$$SLUG.php" && \
	docker compose cp app:/tmp/fontconv/$$SLUG.z "$$FONTS_DIR/$$SLUG.z" && \
	$(COMPOSE) exec app bash -c "mkdir -p /var/www/html/storage/app/uploads/fonts && cp /tmp/fontconv/$$SLUG.php /var/www/html/storage/app/uploads/fonts/ && cp /tmp/fontconv/$$SLUG.z /var/www/html/storage/app/uploads/fonts/" && \
	echo "" && \
	echo "--- Committing font files ---" && \
	git add "$$FONTS_DIR/$$SLUG.php" "$$FONTS_DIR/$$SLUG.z" && \
	git commit -m "font: add $$SLUG FPDF font files" && \
	echo "" && \
	echo "Done. Font committed to $$(git branch --show-current) and copied into the dev uploads volume."

# ── Release & Deploy ─────────────────────────────────────────────────────────
BUMP ?= patch

precheck: ## Fetch origin, report branch/divergence state, abort if the local branch is behind origin/develop
	@git fetch origin
	@echo "Branch: $$(git rev-parse --abbrev-ref HEAD)"
	@echo "Dirty files: $$(git status --porcelain | wc -l | tr -d ' ')"
	@behind=$$(git rev-list --count HEAD..origin/develop); \
	ahead=$$(git rev-list --count origin/develop..HEAD); \
	echo "Behind origin/develop: $$behind commit(s)"; \
	echo "Ahead of origin/develop: $$ahead commit(s)"; \
	if [ "$$behind" -gt 0 ]; then \
		echo ""; \
		echo "FAIL: local branch is $$behind commit(s) behind origin/develop."; \
		echo "Sync before releasing: git pull --rebase origin develop (or merge). See release skill Stage 0."; \
		exit 1; \
	fi
	@echo ""
	@echo "OK: branch is in sync"


tag: ## Bump APP_VERSION, merge develop->main, create vX.Y.Z tag, push (triggers CI). Use BUMP=minor|major.
	@echo "--- Switching to main and pulling latest ---"
	git checkout main
	git pull origin main
	@echo ""
	@echo "--- Merging develop into main ---"
	git merge develop
	@echo ""
	@echo "--- Bumping APP_VERSION ($(BUMP)) ---"
	@NEW_VERSION=$$(bash scripts/bump-version.sh $(BUMP)) && \
	echo "New version: $$NEW_VERSION" && \
	git add versions.env && \
	git commit -m "release: v$$NEW_VERSION" && \
	git tag "v$$NEW_VERSION" && \
	echo "" && \
	echo "--- Pushing main + tag ---" && \
	git push origin main && \
	git push origin "v$$NEW_VERSION" && \
	echo "" && \
	echo "Tagged and pushed v$$NEW_VERSION -- GitHub Actions will build webapp image." && \
	echo "" && \
	echo "--- Switching back to develop ---" && \
	git checkout develop


DEPLOY_ENV ?= deploy.env
TAG ?= $(shell git describe --tags --exact-match 2>/dev/null || echo "")
GIT_BRANCH ?= $(shell git rev-parse --abbrev-ref HEAD 2>/dev/null || echo "unknown")
GIT_HASH ?= $(shell git rev-parse --short HEAD 2>/dev/null || echo "unknown")

deploy: ## Deploy current src/ to Plesk via FTP. Use TAG=v1.0.3 to set version, DEPLOY_ENV=file to override credentials.
	@if [ ! -f $(DEPLOY_ENV) ]; then \
		echo "Error: $(DEPLOY_ENV) not found. Copy deploy.env.example and fill in values."; \
		exit 1; \
	fi
	@if [ -n "$$(git status --porcelain)" ]; then \
		echo "Error: working tree is not clean:"; \
		git status --short; \
		echo "Commit or stash your changes first (including any composer.lock bump) so the deploy matches the git state."; \
		exit 1; \
	fi
	@git fetch origin
	@behind=$$(git rev-list --count HEAD..origin/develop); \
	if [ "$$behind" -gt 0 ]; then \
		echo "Error: local branch is $$behind commit(s) behind origin/develop — sync before deploying"; \
		exit 1; \
	fi
	@if ! bash scripts/pending-bump.sh; then \
		echo "Error: no Laravel bump pending since the last release — nothing to deploy."; \
		exit 1; \
	fi
	@grep -m2 -A1 '"name": "laravel/framework"' src/composer.lock | grep version
	@echo "--- Deploying via ephemeral container ---"
	@source versions.env && \
	docker run --rm \
		--env-file $(DEPLOY_ENV) \
		-e DEPLOY_TAG=$(TAG) \
		-e GIT_BRANCH=$(GIT_BRANCH) \
		-e GIT_HASH=$(GIT_HASH) \
		-v "$(PWD)/src:/deploy/src:ro" \
		-v "$(PWD)/scripts:/deploy/scripts:ro" \
		-v "$(PWD)/versions.env:/deploy/versions.env:ro" \
		-w /deploy \
		php:$${PHP_VERSION}-cli \
		bash -c " \
			apt-get update -qq && apt-get install -y -qq lftp curl unzip > /dev/null 2>&1 && \
			curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer > /dev/null 2>&1 && \
			cp -a /deploy/src /tmp/src && \
			cd /tmp/src && composer install --no-dev --optimize-autoloader --no-interaction --no-ansi --ignore-platform-reqs && \
			SRC_DIR=/tmp/src SKIP_VENDOR_BUILD=1 bash /deploy/scripts/deploy.sh \
		"
	@echo "--- Deploy complete ---"

deploy-t1: ## Deploy current src/ to T1 staging (t1-awards.hb9vc.ch) via FTP. Uses deploy-t1.env + src/.env.t1.
	@if [ ! -f deploy-t1.env ]; then \
		echo "Error: deploy-t1.env not found. Copy deploy-t1.env.example and fill in values."; \
		exit 1; \
	fi
	@if [ -n "$$(git status --porcelain)" ]; then \
		echo "Error: working tree is not clean:"; \
		git status --short; \
		echo "Commit or stash your changes first (including any composer.lock bump) so the deploy matches the git state."; \
		exit 1; \
	fi
	@git fetch origin
	@behind=$$(git rev-list --count HEAD..origin/develop); \
	if [ "$$behind" -gt 0 ]; then \
		echo "Error: local branch is $$behind commit(s) behind origin/develop — sync before deploying"; \
		exit 1; \
	fi
	@if ! bash scripts/pending-bump.sh; then \
		echo "Error: no Laravel bump pending since the last release — nothing to deploy."; \
		exit 1; \
	fi
	@grep -m2 -A1 '"name": "laravel/framework"' src/composer.lock | grep version
	@echo "--- Deploying to T1 staging via ephemeral container ---"
	@source versions.env && \
	docker run --rm \
		--env-file deploy-t1.env \
		-e DEPLOY_TAG=$(TAG) \
		-e GIT_BRANCH=$(GIT_BRANCH) \
		-e GIT_HASH=$(GIT_HASH) \
		-e ENV_FILE=t1 \
		-v "$(PWD)/src:/deploy/src:ro" \
		-v "$(PWD)/scripts:/deploy/scripts:ro" \
		-v "$(PWD)/versions.env:/deploy/versions.env:ro" \
		-w /deploy \
		php:$${PHP_VERSION}-cli \
		bash -c " \
			apt-get update -qq && apt-get install -y -qq lftp curl unzip > /dev/null 2>&1 && \
			curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer > /dev/null 2>&1 && \
			cp -a /deploy/src /tmp/src && \
			cd /tmp/src && composer install --no-dev --optimize-autoloader --no-interaction --no-ansi --ignore-platform-reqs && \
			SRC_DIR=/tmp/src SKIP_VENDOR_BUILD=1 bash /deploy/scripts/deploy.sh \
		"
	@echo "--- T1 deploy complete ---"


# ── Smoke Tests ─────────────────────────────────────────────────────────────
SMOKE_IMAGE ?= node:22-slim
SMOKE_EXPECT ?=

smoke-t1: ## Read-only Playwright smoke test against T1 staging (t1-awards.hb9vc.ch) in an ephemeral container. No login or mutation.
	@echo "--- Smoke-testing T1 staging ---"
	@docker run --rm \
		-e BASE_URL=https://t1-awards.hb9vc.ch \
		-e EXPECT_MARKER=$(or $(SMOKE_EXPECT),$(GIT_HASH)) \
		-e SEARCH_CALLSIGN=HB9VC \
		-v "$(PWD)/scripts:/smoke:ro" \
		-w /smoke \
		$(SMOKE_IMAGE) \
		sh -c "mkdir -p /tmp/smoke-work && cp /smoke/smoke-test.mjs /tmp/smoke-work/ && cd /tmp/smoke-work && npm install --no-save playwright > /dev/null && npx playwright install --with-deps chromium && node smoke-test.mjs"

smoke-prod: ## Read-only Playwright smoke test against production (awards.hb9vc.ch) in an ephemeral container. No login or mutation. Skip profile/logbook rendering.
	@echo "--- Smoke-testing production ---"
	@docker run --rm \
		-e BASE_URL=https://awards.hb9vc.ch \
		-e EXPECT_MARKER=$(or $(SMOKE_EXPECT),$(APP_VERSION)) \
		-e SEARCH_CALLSIGN=HB9VC \
		-v "$(PWD)/scripts:/smoke:ro" \
		-w /smoke \
		$(SMOKE_IMAGE) \
		sh -c "mkdir -p /tmp/smoke-work && cp /smoke/smoke-test.mjs /tmp/smoke-work/ && cd /tmp/smoke-work && npm install --no-save playwright > /dev/null && npx playwright install --with-deps chromium && node smoke-test.mjs"

# ── Nuke ──────────────────────────────────────────────────────────────────────
fresh: ## Destroy all containers + volumes and start fresh
	$(COMPOSE) down -v
	$(COMPOSE) up -d

help: ## Show this help
	@grep -E '^[a-zA-Z_0-9-]+:.*?## .*$$' Makefile | \
		awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'

.DEFAULT_GOAL := help
