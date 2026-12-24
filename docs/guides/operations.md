# Operations guide

Read it before touching the Dockerfile, the production image, FrankenPHP worker mode, CI, release tags, exception tracking or deploy.

## Deploy

```bash
make deploy          # run the release tag's image (published by CI) on the server (`TAG=<tag>` overrides) (defaults: debian@duprat.cloud:/mnt/mossytrunk, sudo docker; override DEPLOY_HOST/DEPLOY_DIR/REMOTE_DOCKER); make push = manual push after `make qa`; `make release` tags origin/main `vYYYY.MM.DD.HHMM` (CI publishes only `v*` tags); `make deploy` refuses an image CI did not publish
```

Quotes and invoices need the `gotenberg` service for their PDF: `make up` does not start it, run `docker compose up -d gotenberg` (tests and e2e use `FakePdfConverter`). The dev image needs `ext-gd` (`make build` after pulling a `Dockerfile` change).

## PostgreSQL version

Development, tests, e2e, CI and the verify skills run PostgreSQL 19. Production picks its version from `POSTGRES_MAJOR` in the server's `.env` (18 without it): [upgrading it](../../deploy/README.md#upgrade-to-postgresql-19).

A development volume made by PostgreSQL 18 does not start on 19: `make up` fails and `docker compose logs database` shows the image's message about old databases. The data is still there. To keep it, from the main checkout:

```bash
docker compose down
docker run -d --name mossytrunk-pg18 -v mossytrunk_database_data:/var/lib/postgresql postgres:18-alpine
docker exec mossytrunk-pg18 sh -c 'until pg_isready -h 127.0.0.1 -U app; do sleep 1; done'
docker exec mossytrunk-pg18 pg_dump -U app -Fc app > app-pg18.dump
docker stop mossytrunk-pg18 && docker rm mossytrunk-pg18
docker run --rm -i postgres:18-alpine pg_restore -f /dev/null < app-pg18.dump && echo OK
```

Continue only if it printed `OK` and none of the commands above failed: the next block deletes the 18 data, and `app-pg18.dump` is then the only copy.

```bash
docker volume rm mossytrunk_database_data
docker compose up -d --wait database
docker compose exec -T database pg_restore -U app -d app --exit-on-error < app-pg18.dump
make up
```

To start over instead: `docker compose down`, `docker volume rm mossytrunk_database_data` (deletes the data), `make up db fixtures`. A `verify-mossytrunk` stack left from before is cleared by `.claude/skills/verify-mossytrunk/verify down`.

## Known vulnerabilities

A new vulnerability in a locked dependency shows up in one of these places:

| Where | What it sees | How it reaches you |
|---|---|---|
| Dependabot alert, in the repository's Security tab | Composer and npm packages, development ones included, once GitHub's advisory database has the vulnerability | only there: nobody is emailed (Louis's choice) |
| `audit.yml`, every day on `main` (`make audit-php` and `make audit-js`) | Composer packages, development ones included, from Packagist's database, which has advisories GitHub's lacks (the Twig ones of 21 December 2026); npm packages of production only | the run is red and names the package; GitHub emails whoever added the workflow, or last changed its `cron` line |
| `PHP audit` and `JS audit` of a pull request | the same as `audit.yml` | the pull request is blocked, only when it changes `composer.lock` or `package-lock.json` |

This holds for mossytrunk, mossydew, website and mossy-meal; the pull requests Dependabot can open to fix an alert are off. Each real vulnerability gets a ticket in its repo. `audit.yml` can also be red because Packagist or npm did not answer: run it again. In a public repository GitHub stops a schedule after 60 days without activity: `gh workflow enable audit.yml` starts it again.

```bash
gh api repos/<owner>/<repo>/vulnerability-alerts -i                # 204 = alerts are on
gh api 'repos/<owner>/<repo>/dependabot/alerts?state=open'         # the open ones
gh workflow run audit.yml                                          # audit main now
```

## Production image, CI and exception tracking

Production: `Dockerfile` stages `base` → `vendor`/`assets` → `prod` (the last stage `dev` is what `compose.yaml` builds). `docker/php/docker-entrypoint.sh` waits for the DB, migrates, warms the cache. The `prod` image serves Symfony in **FrankenPHP worker mode** (`docker/frankenphp/Caddyfile`: one booted kernel handles many requests, versioned `/build` assets cached as immutable), so services must keep no per-request state in properties (build per-call objects like `ImportedCatalogue` with `new`, or implement `ResetInterface`); `app` cache is APCu in prod.

GitHub Actions has one workflow per event, synced with the other apps from `~/Sites/mossyleaf-studio/toolchain`, like `common.mk`; only `mutation.yml` is this app's own:

| `.github/workflows/` | Runs on | Does |
|---|---|---|
| `pr.yml` | pull request, or by hand | the checks the change needs, one job per tool, in two stages (below), then `gate`, which sums every job's result: a skipped job counts as passed, a failed or cancelled one does not (`make ci` runs everything locally in one go) |
| `main.yml` | push to `main` | fills the caches the other two read: the dev image, vendor and node_modules (`warm`), the `prod` image built without being pushed (`image`) |
| `mutation.yml` | push to `main` that changes a folder of `infection.json5.dist`, `tests/{Unit,Support,Fixtures}`, `infection.json5.dist` or `rules.json`, or by hand | `make mutation`: the folder limits of `mutationMsi` in `rules.json`. It blocks nothing, takes 3 to 4 minutes and is stopped after 30 |
| `release.yml` | `v*` tag | builds the `prod` image and pushes it by digest, tags it on Docker Hub (`publish`: `docker.io/injust/mossytrunk:<tag>` + `:latest`, public), then publishes the tag's changelog as its GitHub release (`release-notes`: git-cliff with the synced `cliff.toml`, Angular sections Features, Bug Fixes, Performance Improvements… built from the conventional PR titles since the previous `v*` tag) |
| `audit.yml` | every day at 05:23 UTC, or by hand | audits the locked dependencies ([known vulnerabilities](#known-vulnerabilities)) |

A pull request runs only the tools that read what it changed:

| Stage | Jobs |
|---|---|
| Always | `Attribution`, `House rules` |
| `Prepare` | `bin/ci_plan.py` reads the changed files and the app's `CHECKS` (`make -s print-CHECKS`) and picks the jobs; the dev image and the dependencies are built here, once, when the cache does not have them |
| `lint` | PHP-CS-Fixer, PHPStan, Deptrac (PHP), ESLint and typecheck (JS, TS, Vue), PHP audit (`composer.lock`), JS audit (`package-lock.json`) |
| `test` and `e2e`, once linting has passed | PHPUnit with the CRAP limits (its coverage is kept as the `coverage` artifact), Vitest, e2e in 3 shards |
| `Mutation`, once the tests have passed | Infection on the lines of `src` the pull request changes, with the `coverage` artifact; only when a PHP file of `src` changed, and only in an app whose `Makefile` names its target in `MUTATION` |

Documentation only (`docs/`, `*.md`, `.claude/`) runs the first line. A file no tool is known to read (`Makefile`, `Dockerfile`, `compose.yaml`, a workflow, a new kind of file) runs everything. When a tool starts reading files outside its usual folders (a PHP test that opens a file of `assets/`), declare them in `rules.json`, `"ci": {"crap": ["assets/vue/i18n/*"]}`, or a pull request that changes them skips it. `python3 bin/ci_plan.py origin/main` prints what a branch would run.

When `Mutation` is red, the end of its log names each mutant and the rule it breaks ([how to read it](testing.md#testing-expectations)). It takes under two minutes on most pull requests; a mutant that escapes costs the most, since every test that runs its line has to finish, then PHPStan (15 minutes for the 155 escaped mutants of #537, the largest so far). It is stopped after 30 minutes, and `gate` then fails: the change was not judged, so split the pull request or test it better, do not raise the limit.

When `mutation.yml` is red on `main`, GitHub emails the author of the merge, and the end of the `make mutation` step names each folder:

- **below its ratchet**: a test stopped catching a mutant. The `infection` artifact lists the escaped mutants with their diffs. Restore or replace the test in a new pull request; never lower the limit.
- **raise its ratchet**: the tests got better. Write the new number in `rules.json`.
- **timed out twice**: see [testing.md](testing.md#testing-expectations).

The merge that broke it is that commit or an earlier one whose run was cancelled by the next. `gh workflow run mutation.yml --ref <branch>` checks a branch.

`main.yml` and `release.yml` share the image build (`.github/actions/prod-image`) and the Docker Hub login (`.github/actions/docker-hub`, with the `DOCKERHUB_USERNAME`/`DOCKERHUB_TOKEN` repository secrets). `main` only takes pull requests (ruleset: no direct push, squash merge only, `gate` must pass).

`GET /health` answers 200 (empty body) when `SELECT 1` works and 503 otherwise, with no session, no transaction (`transactional: false` route default skipped by `RequestTransaction`) and no auth (the `dev` firewall has `security: false` for it); the `prod` image's `HEALTHCHECK` curls it. **Exception tracking**: `sentry/sentry-symfony` (bundle in prod and test only) reports unhandled exceptions and Monolog `error`+ records (`Sentry\Monolog\LogToSentryIssueHandler`, and `ExceptionToSentryIssueHandler` for a record that carries an exception, prod) to the self-hosted GlitchTip (own compose project, shared by several apps: `glitchtip/` in the server configuration repo, `duprat-cloud`) when `SENTRY_DSN` is set (optional: empty = nothing sent, dev/e2e/CI never set it, so it is not in the entrypoint's `REQUIRED_ENV`); release = `SENTRY_RELEASE` (the image `TAG`, set by `deploy/compose.yaml`), environment = `prod`; `data_collection` off (no user, cookies, bodies or database parameters), no request body, and `Shared\Infrastructure\Monitoring\ErrorEventFilter` (`before_send`) drops what the app answers itself (`DomainException` 422/404, 4xx `HttpExceptionInterface`, `AccessDeniedException`, `AuthenticationException`, `UniqueConstraintViolationException` 409), strips headers, cookies, query string, user and the log context from the rest, and replaces the message of a DBAL or HttpClient exception (SQL parameters, remote answers) with its class (`ExceptionMessageScrubber`); `ErrorEventFilterGuardTest` fails when a `kernel.exception` listener is not listed with the exceptions it turns into a 4xx, each of which the filter must drop; tests use `FakeErrorTransport` (records only while `SENTRY_DSN` is non-empty). **Browser side**: the same DSN (read by Twig globals `sentry_dsn`/`sentry_release` from `SENTRY_DSN`/`SENTRY_RELEASE`) reaches the page as `data-sentry-dsn`, `data-sentry-release` and `data-sentry-environment` on `<html>` (only when the DSN is non-empty); `assets/app.js` calls `startMonitoring` (`assets/vue/monitoring/index.ts`), which loads `@sentry/vue` through a dynamic `import()` (own lazy chunk, never requested without a DSN) with `dataCollection` off (no user, cookies, headers, bodies or query params), no tracing, no replay; `capture()` runs in the `vue:before-mount` error handler of every page app (global errors and unhandled rejections come from the SDK itself); the pure `beforeSend` and `beforeBreadcrumb` (`monitoring/filter.ts`, vitest) drop `ApiError`, `AbortError` and extension frames, keep only the URL without query string and only navigation and click breadcrumbs. Webpack emits source maps in production too (`/build/*.js.map`); GlitchTip needs them uploaded for the release, which `sh bin/upload-sourcemaps IMAGE:TAG` (after `make deploy`; `GLITCHTIP_URL`/`GLITCHTIP_ORG`/`GLITCHTIP_PROJECT`/`GLITCHTIP_TOKEN` in `.deploy.env`) does from the published image. Errors captured while the SDK chunk loads are queued and flushed once it is up; a failed chunk load is swallowed. Never send a test event to GlitchTip: tests mock the SDK. Server files live in `deploy/` (see `deploy/README.md`); the port is `APP_PORT`, reverse-proxy trust via `SYMFONY_TRUSTED_PROXIES`/`SYMFONY_TRUSTED_HEADERS` env. A new env var must be added to `deploy/.env.dist`: the `deploy-env` house rule (`make rules`) fails on any `%env()%` or `#[Autowire(env:)]` read without a `default` processor that is neither listed there nor in `rules.json` `envOutsideDeploy` (name → reason prod does not need it), and on any read var that `.env.dist` lists but the `REQUIRED_ENV` line of `docker/php/docker-entrypoint.sh` omits: the prod container refuses to start when one of those is empty.
