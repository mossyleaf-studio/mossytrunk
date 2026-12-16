IMAGE ?= docker.io/injust/mossytrunk
DEPLOY_HOST ?= debian@duprat.cloud
DEPLOY_DIR ?= /mnt/mossytrunk
CHECKS = cs phpstan deptrac audit crap lint-js test-js
lint-js:
	npm run lint
rules-test:
	python3 -m unittest tests/test_rules.py
E2E_SERVICES = php-e2e oidc
E2E_ENV = -e TEST_TOKEN=1
E2E_RESET = $(EXEC) php-e2e curl -sf -X POST http://localhost:2019/frankenphp/workers/restart
E2E_SEED =
E2E_LANES ?= 4
RULES_BEFORE = rules-test

include common.mk

.PHONY: lint-js rules-test
