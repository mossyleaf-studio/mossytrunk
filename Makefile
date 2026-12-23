IMAGE ?= docker.io/injust/mossytrunk
DEPLOY_HOST ?= debian@duprat.cloud
DEPLOY_DIR ?= /mnt/mossytrunk
SMOKE_URL ?= https://mossytrunk.mossyleaf.studio
CHECKS = cs phpstan deptrac audit crap lint-js test-js
MUTATION = mutation-changed
lint-js:
	npm run lint
rules-test:
	python3 -m unittest tests/test_rules.py tests/test_changed_lines.py tests/test_check.py
E2E_SERVICES = php-e2e oidc
E2E_ENV = -e TEST_TOKEN=1
E2E_RESET = $(DC) --profile e2e restart php-e2e && \
	lane=1; while [ $$lane -le $(E2E_LANES) ]; do \
		tries=0; \
		until $(EXEC) php-e2e curl -sf -o /dev/null --max-time 5 http://localhost:800$$lane/$(E2E_ASSETS_DIR)/entrypoints.json; do \
			tries=$$((tries + 1)); \
			[ $$tries -lt 30 ] || { echo "e2e lane $$lane did not answer" >&2; exit 1; }; \
			sleep 1; \
		done; \
		lane=$$((lane + 1)); \
	done
E2E_SEED =
E2E_LANES ?= $(if $(CI),4,6)
RULES_BEFORE = rules-test
PHPUNIT_PROCESSES ?= $(if $(CI),4,6)
MUTATION_BASE ?= origin/main
QA_PROJECT = $(notdir $(CURDIR))-qa
QA_ENV = env COMPOSE_PROJECT_NAME=$(QA_PROJECT) APP_SOURCE=app_source POSTGRES_FSYNC=off HTTP_PORT=0 POSTGRES_PORT=0 OIDC_PORT=0
QA_BEFORE = qa-source
QA_AFTER = $(QA_ENV) bin/qa-source down

include common.mk

.PHONY: check qa-source lint-js rules-test db-test-copies test-timing mutation mutation-changed soak smoke-prod

crap: PHPUNIT = php -d pcov.enabled=1 vendor/bin/paratest --processes=$(PHPUNIT_PROCESSES) --passthru-php='-d pcov.enabled=1'
test: db-test-copies

db-test-copies: db-test ## One copy of the test database per parallel PHPUnit process
	process=1; while [ $$process -le $(PHPUNIT_PROCESSES) ]; do \
		$(EXEC) database psql -U $(POSTGRES_USER) -d postgres -q -c "DROP DATABASE IF EXISTS app_test$$process" -c "CREATE DATABASE app_test$$process TEMPLATE app_test" || exit 1; \
		process=$$((process + 1)); \
	done

check: ## Only what the branch changed: style, types, related tests, mutants (BASE=<commit> after a fix, TESTS=<paths> to add tests)
	python3 bin/check.py --base $(or $(BASE),origin/main) $(TESTS)

qa-source: ## Copy the checkout into the volume the gate runs on (its own compose project, away from the slow bind mount) and start that stack
	$(QA_ENV) bin/qa-source up

test-timing: db-test ## Wall-clock budgets of the heavy pages (#[Group('timing')]), without coverage
	$(PHP) php bin/phpunit --group timing

mutation: ## Infection on the money and stock domain (unit suite), fails when a folder's MSI falls below its ratchet in rules.json
	$(PHP) vendor/bin/infection --threads=max --no-progress --logger-github=false --debug
	$(PHP) php bin/mutation var/infection/infection.json

mutation-changed: $(if $(CI),,crap) db-test-copies ## Infection on the lines of src changed since MUTATION_BASE, against all PHPUnit tests (CI reuses the coverage of its PHPUnit job)
	$(CONSOLE) cache:warmup --env=test
	lines="$$(bin/changed-lines $(MUTATION_BASE))" && printf '%s\n' "$$lines" | $(DC) exec -T php bin/mutation-changed $(PHPUNIT_PROCESSES)

soak: assets-e2e ## Soak one never-restarted e2e worker (SOAK_BATCHES, default 25); on demand, not in qa or CI
	$(MAKE) e2e-run E2E_LANES=1 PLAYWRIGHT_ARGS="--config soak.config.js"

smoke-prod: ## Read-only anonymous checks of SMOKE_URL (health, sign-in redirect, assets); make deploy runs them after each deploy
	sh bin/smoke-prod $(SMOKE_URL)
