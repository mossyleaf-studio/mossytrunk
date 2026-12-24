IMAGE ?= docker.io/injust/mossytrunk
DEPLOY_HOST ?= debian@duprat.cloud
DEPLOY_DIR ?= /mnt/mossytrunk
SMOKE_URL ?= https://mossytrunk.mossyleaf.studio
CHECKS = cs phpstan deptrac audit crap lint-js test-js
MUTATION = mutation-changed
lint-js:
	npm run lint
rules-test:
	python3 -m unittest tests/test_rules.py tests/test_changed_lines.py tests/test_check.py tests/test_gate.py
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
MUTATION_BASE ?= $(or $(BASE),origin/main)
FILES ?=
QA_PROJECT = $(notdir $(CURDIR))-qa
QA_ENV = env COMPOSE_PROJECT_NAME=$(QA_PROJECT) APP_SOURCE=app_source POSTGRES_FSYNC=off HTTP_PORT=0 POSTGRES_PORT=0 OIDC_PORT=0
QA_BEFORE = qa-source
QA_AFTER = $(QA_ENV) bin/qa-source down

include common.mk

.PHONY: check gate gate-alone invariants journeys qa-source lint-js rules-test db-test-copies test-timing mutation mutation-changed soak smoke-prod

crap: PHPUNIT = php -d pcov.enabled=1 vendor/bin/paratest --processes=$(PHPUNIT_PROCESSES) --passthru-php='-d pcov.enabled=1'
test: db-test-copies

db-test-copies: db-test ## One copy of the test database per parallel PHPUnit process
	process=1; while [ $$process -le $(PHPUNIT_PROCESSES) ]; do \
		$(EXEC) database psql -U $(POSTGRES_USER) -d postgres -q -c "DROP DATABASE IF EXISTS app_test$$process" -c "CREATE DATABASE app_test$$process TEMPLATE app_test" || exit 1; \
		process=$$((process + 1)); \
	done

check: ## Only what the branch changed: style, types, related tests (BASE=<commit> after a fix, TESTS=<paths> to add tests)
	python3 bin/check.py --base $(or $(BASE),origin/main) $(TESTS)

gate: ## What a branch changed, checked in full before its pull request, every failure in one run: types, tests, mutants, e2e specs, journey scripts, stock and order promises (CI checks the rest)
	mkdir -p var && lockf -k -t 3600 var/gate.lock $(MAKE) gate-alone

gate-alone:
	$(QA_ENV) APP_SOURCE=./ python3 bin/check.py --style --base $(MUTATION_BASE)
	$(QA_ENV) bin/qa-source up
	$(QA_ENV) python3 bin/gate.py $(MUTATION_BASE); status=$$?; $(QA_AFTER); exit $$status

invariants: ## Stock and order promises (verify-mossytrunk-invariants)
	sh .claude/skills/verify-mossytrunk-invariants/check.sh

VERIFY = .claude/skills/verify-mossytrunk/verify
JOURNEYS ?=
STOP ?=
TICKET = $(patsubst ticket-%,%,$(filter ticket-%,$(notdir $(CURDIR))))
JOURNEYS_ENV = $(if $(TICKET),env VERIFY_TICKET=$(TICKET) VERIFY_REVIEWER=4,lockf -t 1800 $(or $(TMPDIR),/tmp)/ticket-verify-mossytrunk.lock env -u VERIFY_TICKET -u VERIFY_REVIEWER)
journeys: ## Replay the JOURNEYS scripts of verify-mossytrunk, each on fresh fixtures (on the stack of the ticket in a ticket-<N> worktree, else on the shared one, one run at a time)
	$(JOURNEYS_ENV) env -u APP_SOURCE sh -ec 'stopped() { [ -e "$(STOP)" ] && echo "stopped: another step of the gate failed"; }; stopped && exit; trap "$(VERIFY) down" EXIT; $(VERIFY) up; status=0; for journey in $(JOURNEYS); do stopped && break; $(VERIFY) reset; $(VERIFY) run $$journey || status=1; done; exit $$status'

qa-source: ## Copy the checkout into the volume the gate runs on (its own compose project, away from the slow bind mount) and start that stack
	$(QA_ENV) bin/qa-source up

test-timing: db-test ## Wall-clock budgets of the heavy pages (#[Group('timing')]), without coverage
	$(PHP) php bin/phpunit --group timing

mutation: ## Infection on the money and stock domain (unit suite), fails when a folder's MSI falls below its ratchet in rules.json
	$(PHP) vendor/bin/infection --threads=max --no-progress --logger-github=false --debug
	$(PHP) php bin/mutation var/infection/infection.json

mutation-changed: $(if $(CI)$(COVERED),,crap) db-test-copies ## Infection on the lines of src changed since MUTATION_BASE, in FILES only when given (files or folders), against all PHPUnit tests (CI and make gate reuse the coverage of the PHPUnit run before it)
	$(CONSOLE) cache:warmup --env=test
	lines="$$(bin/changed-lines $(MUTATION_BASE) $(FILES))" && printf '%s\n' "$$lines" | $(DC) exec -T php bin/mutation-changed $(PHPUNIT_PROCESSES)

soak: assets-e2e ## Soak one never-restarted e2e worker (SOAK_BATCHES, default 25); on demand, not in qa or CI
	$(MAKE) e2e-run E2E_LANES=1 PLAYWRIGHT_ARGS="--config soak.config.js"

smoke-prod: ## Read-only anonymous checks of SMOKE_URL (health, sign-in redirect, assets); make deploy runs them after each deploy
	sh bin/smoke-prod $(SMOKE_URL)
