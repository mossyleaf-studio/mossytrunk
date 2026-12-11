IMAGE ?= docker.io/injust/mossytrunk
DEPLOY_HOST ?= debian@duprat.cloud
DEPLOY_DIR ?= /mnt/mossytrunk
CHECKS = cs phpstan deptrac audit crap
E2E_SERVICES = php-e2e oidc
E2E_ENV = -e TEST_TOKEN=1
E2E_RESET = $(EXEC) php-e2e curl -sf -X POST http://localhost:2019/frankenphp/workers/restart
E2E_SEED =
E2E_LANES ?= 4

include common.mk
