DC = docker compose
NO_TTY = $(if $(CI),-T)
EXEC = $(DC) exec $(NO_TTY)
RUN = $(DC) run $(NO_TTY) --rm
PHP = $(EXEC) php
CONSOLE = $(PHP) php bin/console

TAG ?= $(shell git describe --tags --exact-match --match 'v*' 2>/dev/null || git rev-parse --short=7 HEAD)
RELEASE_TAG ?= v$(shell date -u +%Y.%m.%d.%H%M)
PLATFORM ?= linux/amd64
REMOTE_DOCKER ?= sudo -n docker
SMOKE_URL ?=
-include .deploy.env
DEPLOY_FILES ?= deploy/compose.yaml deploy/.env.dist deploy/README.md

UP_SERVICES ?= php database node oidc
CI_SERVICES ?= php database oidc
CHECKS ?= cs phpstan deptrac audit crap test-js
CHECKS_AFTER ?=
MUTATION ?=
BRANCH_CHECKS ?=
RULES_BEFORE ?=
MUTATION_BEFORE ?=
RULES_TESTS ?=
QA_BEFORE ?=
QA_AFTER ?= :
QA_ENV ?=
LINT_JS_PATHS ?= assets e2e
PHPUNIT = php bin/phpunit
PHPUNIT_ARGS ?=
CRAP_MAX ?= 10
COVERAGE = var/coverage
CRAP_REPORT = $(COVERAGE)/crap4j.xml

E2E_ASSETS_DIR ?= build-e2e
E2E_SERVICES ?= php-e2e
E2E_ENV ?=
E2E_RESET ?=
E2E_CONSOLE = $(EXEC) $(E2E_ENV) php-e2e php bin/console
E2E_SEED ?= $(E2E_CONSOLE) doctrine:fixtures:load --no-interaction --env=test
E2E_LANES ?= 1
POSTGRES_USER ?= app
PLAYWRIGHT_ARGS ?=
export E2E_ASSETS_DIR

OUTPUT_SYNC = $(if $(filter output-sync,$(.FEATURES)),--output-sync=target)
BUILD = docker buildx build --platform $(PLATFORM) --target prod -t $(IMAGE):$(TAG) -t $(IMAGE):latest
NEEDS_DEPLOY_TARGET = @test -n "$(DEPLOY_HOST)" -a -n "$(DEPLOY_DIR)" || { echo "Set DEPLOY_HOST and DEPLOY_DIR (e.g. in .deploy.env)"; exit 1; }

.PHONY: rules up down build install assets assets-e2e db db-test fixtures migration test crap test-unit test-functional test-js lint-js deptrac phpstan cs cs-fix audit audit-php audit-js e2e e2e-run qa ci ci-up ci-deps ci-node ci-assets ci-lint ci-build ci-warmup ci-checks ci-e2e image push release deploy deploy-files

up: ## Start the dev stack (URLs at the top of the Makefile)
	$(DC) up -d --wait $(UP_SERVICES)

down:
	$(DC) down

build:
	$(DC) build

install:
	$(PHP) composer install
	$(RUN) --no-deps node npm install

assets:
	$(RUN) --no-deps node npm run build

assets-e2e:
	$(RUN) --no-deps -e ASSETS_DIR=$(E2E_ASSETS_DIR) node npm run build

db: ## Create and migrate the dev database
	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

fixtures: db ## Reset the dev database with demo data
	$(CONSOLE) doctrine:fixtures:load --no-interaction --purge-with-truncate

db-test: ## Create and migrate the test database
	$(CONSOLE) doctrine:database:create --if-not-exists --env=test
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration --env=test

migration: ## Generate a migration from mapping changes
	$(CONSOLE) doctrine:migrations:diff --no-interaction

test: db-test ## PHPUnit (unit + functional)
	$(PHP) $(PHPUNIT) $(PHPUNIT_ARGS)

crap: PHPUNIT = php -d pcov.enabled=1 bin/phpunit
crap: PHPUNIT_ARGS = --coverage-crap4j $(CRAP_REPORT) --coverage-xml $(COVERAGE)/coverage-xml --log-junit $(COVERAGE)/junit.xml --exclude-group timing
crap: test ## PHPUnit with coverage, fails when a src method has a CRAP score above CRAP_MAX
	$(PHP) php bin/crap $(CRAP_REPORT) $(CRAP_MAX)

test-unit:
	$(PHP) php bin/phpunit --testsuite unit

test-functional: db-test
	$(PHP) php bin/phpunit --testsuite functional

test-js: ## Vitest (pure JS modules)
	$(RUN) --no-deps node npx vitest run

ifeq ($(shell grep -E '^lint-js[[:space:]]*:' $(firstword $(MAKEFILE_LIST))),)
lint-js: ## ESLint on LINT_JS_PATHS, then vue-tsc when the app has a tsconfig.json
	$(RUN) --no-deps node npx --no-install eslint --max-warnings 0 $(LINT_JS_PATHS)
	$(if $(wildcard tsconfig.json),$(RUN) --no-deps node npx --no-install vue-tsc --noEmit)
endif

ifneq ($(MUTATION),)
ifeq ($(shell grep -E '^mutation-changed[[:space:]]*:' $(firstword $(MAKEFILE_LIST))),)
.PHONY: mutation-changed
mutation-changed: $(if $(CI)$(COVERED),,crap) $(MUTATION_BEFORE) ## Infection on the lines of src changed since MUTATION_BASE or BASE (origin/main), in FILES only when given, with PHPUNIT_PROCESSES processes (4); CI and COVERED reuse the coverage of the PHPUnit run before it
	$(CONSOLE) cache:warmup --env=test
	lines="$$(bin/changed-lines $(or $(MUTATION_BASE),$(BASE),origin/main) $(FILES))" && printf '%s\n' "$$lines" | $(DC) exec -T php bin/mutation-changed $(or $(PHPUNIT_PROCESSES),4)
endif
endif

ifneq ($(filter check,$(BRANCH_CHECKS)),)
ifeq ($(shell grep -E '^check[[:space:]]*:' $(firstword $(MAKEFILE_LIST))),)
.PHONY: check
check: ## Only what the branch changed: style, types and related tests (BASE=<commit>, default origin/main; TESTS=<paths> to add tests)
	python3 bin/check.py --base $(or $(BASE),origin/main) $(TESTS)
endif
endif

ifneq ($(filter gate,$(BRANCH_CHECKS)),)
ifeq ($(shell grep -E '^gate[[:space:]]*:' $(firstword $(MAKEFILE_LIST))),)
.PHONY: gate
GATE_PROJECT = $(shell n=$$(basename '$(CURDIR)' | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9_-' | sed 's/^[_-]*//'); echo "$${n:-app}-$$(printf '%s' '$(CURDIR)' | cksum | cut -d' ' -f1)-gate")
GATE_PORTS = $(addsuffix =0,$(shell grep -ohE '\$$\{[A-Z0-9_]*_PORT' compose.yaml compose.override.yaml 2>/dev/null | tr -d '$${' | LC_ALL=C sort -u))
gate: ## Before the pull request: what its CI will run for what the branch changed, without the steps that passed on the same files (BASE=<commit>, default origin/main)
	mkdir -p var && lockf -k -t 3600 var/gate.lock env COMPOSE_PROJECT_NAME=$(GATE_PROJECT) $(GATE_PORTS) python3 bin/gate.py $(or $(BASE),origin/main)
endif
endif

deptrac: ## Check onion layer dependencies
	$(PHP) vendor/bin/deptrac analyse --no-progress

rules: $(if $(RULES_TESTS),rules-test) $(RULES_BEFORE) ## House rules (rules.json holds the exceptions; the tests of RULES_TESTS and RULES_BEFORE run first)
	python3 bin/rules.py

ifneq ($(RULES_TESTS),)
.PHONY: rules-test
rules-test: ## The app's own tests of its house rules and tooling (RULES_TESTS)
	python3 -m unittest $(RULES_TESTS)
endif

cs: ## Coding standard check
	$(EXEC) php vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Apply the coding standard
	$(EXEC) php vendor/bin/php-cs-fixer fix

phpstan: ## Static analysis (level in phpstan.dist.neon)
	$(PHP) vendor/bin/phpstan analyse --no-progress --memory-limit=1G

audit: audit-php audit-js ## Known vulnerabilities in the locked dependencies

audit-php:
	$(PHP) composer audit

audit-js:
	$(RUN) --no-deps node npm audit --omit=dev --audit-level=low

e2e: assets-e2e ## Playwright against a dedicated APP_ENV=test container
	$(MAKE) e2e-run

e2e-run: ## Playwright against already built assets (E2E_ASSETS_DIR, default build-e2e)
	$(DC) --profile e2e up -d --wait $(E2E_SERVICES)
	$(EXEC) php-e2e php bin/console cache:clear --env=test
	$(E2E_RESET)
	$(E2E_CONSOLE) doctrine:database:drop --force --if-exists --env=test
	$(E2E_CONSOLE) doctrine:database:create --env=test
	$(E2E_CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration --env=test
	$(E2E_SEED)
	lane=2; while [ $$lane -le $(E2E_LANES) ]; do \
		$(EXEC) database psql -U $(POSTGRES_USER) -d postgres -q -c "DROP DATABASE IF EXISTS app_e2e_test$$lane" -c "CREATE DATABASE app_e2e_test$$lane TEMPLATE app_e2e_test1" || exit 1; \
		lane=$$((lane + 1)); \
	done
	$(DC) --profile e2e run $(NO_TTY) --rm -e E2E_LANES=$(E2E_LANES) playwright sh -c "npm ci --no-audit --no-fund && ./node_modules/.bin/playwright test $(PLAYWRIGHT_ARGS)"

qa: $(QA_BEFORE) ## Full local gate: the checks and e2e at the same time (their databases differ)
	$(QA_ENV) $(MAKE) -j6 $(OUTPUT_SYNC) ci-checks e2e; status=$$?; $(QA_AFTER); exit $$status

ci: ci-build ## Full suite from a fresh checkout (GitHub Actions runs each check and e2e shard in a job of its own: bin/ci_plan.py)
	$(MAKE) -j4 $(OUTPUT_SYNC) ci-checks
	$(MAKE) ci-e2e

ci-up:
	$(DC) up -d --wait $(CI_SERVICES)

ci-deps: ## Install PHP and JS dependencies without starting the stack (node_modules links packages of vendor)
	$(RUN) --no-deps php composer install --no-interaction --no-progress
	$(MAKE) ci-node

ci-node: ## Install JS dependencies, unless the CI cache restored them
	test -d node_modules || $(RUN) --no-deps node npm ci --no-audit --no-fund

ci-lint: ## One PHP linter from a fresh checkout, without the database (LINT=phpstan)
	$(RUN) --no-deps php composer install --no-interaction --no-progress
	$(if $(filter phpstan,$(LINT)),$(RUN) --no-deps php php bin/console cache:warmup)
	$(MAKE) $(LINT) EXEC='$(RUN) --no-deps'

ci-assets: ## Build the production assets, unless the CI cache restored them (outside CI, public/build may be old: always built)
	$(if $(CI),test -d public/build || )$(MAKE) assets

ci-build: ci-up ## Install PHP and JS dependencies and build the production assets (node_modules and the assets kept when the CI cache restored them)
	$(PHP) composer install --no-interaction --no-progress
	$(MAKE) ci-node ci-assets

ci-warmup: ci-up ## Start the dev stack and warm its cache (PHPStan reads the dev container)
	$(CONSOLE) cache:warmup

ci-e2e: ## Playwright on the production build (PLAYWRIGHT_ARGS to pick projects or a shard)
	$(MAKE) e2e-run E2E_ASSETS_DIR=build

ci-checks: rules $(CHECKS)
	$(if $(CHECKS_AFTER),$(MAKE) $(CHECKS_AFTER))

image: ## Build the production image locally (IMAGE, TAG, PLATFORM)
	$(BUILD) --load .

push: qa ## Run the full suite, then build and push the production image by hand (CI does it for every v* tag; run docker login first)
	$(BUILD) --push .

release: ## Tag origin/main as RELEASE_TAG (vYYYY.MM.DD.HHMM) and push it: CI builds and publishes IMAGE:<tag> (the suite ran on the PR), then make deploy
	git fetch origin main
	@test "$$(git rev-parse HEAD)" = "$$(git rev-parse origin/main)" || { echo "Check out an up-to-date main first"; exit 1; }
	git tag $(RELEASE_TAG)
	git push origin $(RELEASE_TAG)

deploy-files: ## Copy DEPLOY_FILES (compose, env template, README) to DEPLOY_HOST:DEPLOY_DIR
	$(NEEDS_DEPLOY_TARGET)
	ssh $(DEPLOY_HOST) 'mkdir -p $(DEPLOY_DIR)'
	scp $(DEPLOY_FILES) $(DEPLOY_HOST):$(DEPLOY_DIR)/

deploy: ## Run IMAGE:TAG (published by CI for a v* tag; TAG defaults to the one on HEAD) on DEPLOY_HOST: set TAG in its .env, pull, restart
	$(NEEDS_DEPLOY_TARGET)
	@curl -sf -o /dev/null https://hub.docker.com/v2/repositories/$(patsubst docker.io/%,%,$(IMAGE))/tags/$(TAG) || { echo "$(IMAGE):$(TAG) is not published: the tag CI run builds and publishes it (still running, or failed?)"; exit 1; }
	scp deploy/compose.yaml $(DEPLOY_HOST):$(DEPLOY_DIR)/
	ssh $(DEPLOY_HOST) 'set -e; cd $(DEPLOY_DIR); \
		sed -i "s|^IMAGE=.*|IMAGE=$(IMAGE)|; s|^TAG=.*|TAG=$(TAG)|" .env; \
		$(REMOTE_DOCKER) compose pull app; \
		$(REMOTE_DOCKER) compose up -d --remove-orphans'
	@[ -z "$(SMOKE_URL)" ] || sh bin/smoke-prod $(SMOKE_URL)

print-%: ## Print a make variable (CI reads IMAGE with `make -s print-IMAGE`)
	@echo '$($*)'
