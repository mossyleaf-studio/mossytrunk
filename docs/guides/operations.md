# Operations guide

Read it before touching the Dockerfile, the production image, FrankenPHP worker mode, CI, release tags, exception tracking or deploy.

## Deploy

```bash
make deploy          # run the release tag's image (published by CI) on the server (`TAG=<tag>` overrides) (defaults: debian@duprat.cloud:/mnt/mossytrunk, sudo docker; override DEPLOY_HOST/DEPLOY_DIR/REMOTE_DOCKER); make push = manual push after `make qa`; `make release` tags origin/main `vYYYY.MM.DD.HHMM` (CI publishes only `v*` tags); `make deploy` refuses an image CI did not publish
```

Quotes and invoices need the `gotenberg` service for their PDF: `make up` does not start it, run `docker compose up -d gotenberg` (tests and e2e use `FakePdfConverter`). The dev image needs `ext-gd` (`make build` after pulling a `Dockerfile` change).

## Known vulnerabilities

A new vulnerability in a locked dependency (Composer or npm) shows up as a Dependabot alert: in the repository's Security tab, and by email to those whose GitHub notification settings ask for them. Alerts are on for mossytrunk, mossydew, website and mossy-meal; the pull requests Dependabot can open to fix an alert are off. Each real alert gets a ticket in its repo.

```bash
gh api repos/<owner>/<repo>/vulnerability-alerts -i                # 204 = alerts are on
gh api 'repos/<owner>/<repo>/dependabot/alerts?state=open'         # the open ones
```

## Production image, CI and exception tracking

Production: `Dockerfile` stages `base` → `vendor`/`assets` → `prod` (the last stage `dev` is what `compose.yaml` builds). `docker/php/docker-entrypoint.sh` waits for the DB, migrates, warms the cache. The `prod` image serves Symfony in **FrankenPHP worker mode** (`docker/frankenphp/Caddyfile`: one booted kernel handles many requests, versioned `/build` assets cached as immutable), so services must keep no per-request state in properties (build per-call objects like `ImportedCatalogue` with `new`, or implement `ResetInterface`); `app` cache is APCu in prod.

GitHub Actions has one workflow per event, synced with the other apps from `~/Sites/mossyleaf-studio/toolchain`, like `common.mk`:

| `.github/workflows/` | Runs on | Does |
|---|---|---|
| `pr.yml` | pull request, or by hand | the full suite (`make ci` runs the same locally in one go), then `gate`, which sums every job's result |
| `main.yml` | push to `main` | fills the caches the other two read: the dev image and the dependencies (`warm`), the `prod` image built without being pushed (`image`) |
| `release.yml` | `v*` tag | builds the `prod` image and pushes it by digest, tags it on Docker Hub (`publish`: `docker.io/injust/mossytrunk:<tag>` + `:latest`, public), then publishes the tag's changelog as its GitHub release (`release-notes`: git-cliff with the synced `cliff.toml`, Angular sections Features, Bug Fixes, Performance Improvements… built from the conventional PR titles since the previous `v*` tag) |

`main.yml` and `release.yml` share the image build (`.github/actions/prod-image`) and the Docker Hub login (`.github/actions/docker-hub`, with the `DOCKERHUB_USERNAME`/`DOCKERHUB_TOKEN` repository secrets). `main` only takes pull requests (ruleset: no direct push, squash merge only, `gate` must pass).

`GET /health` answers 200 (empty body) when `SELECT 1` works and 503 otherwise, with no session, no transaction (`transactional: false` route default skipped by `RequestTransaction`) and no auth (the `dev` firewall has `security: false` for it); the `prod` image's `HEALTHCHECK` curls it. **Exception tracking**: `sentry/sentry-symfony` (bundle in prod and test only) reports unhandled exceptions and Monolog `error`+ records (`Sentry\Monolog\Handler`, prod) to the self-hosted GlitchTip (own compose project, shared by several apps: `glitchtip/` in the server configuration repo, `duprat-cloud`) when `SENTRY_DSN` is set (optional: empty = nothing sent, dev/e2e/CI never set it, so it is not in the entrypoint's `REQUIRED_ENV`); release = `SENTRY_RELEASE` (the image `TAG`, set by `deploy/compose.yaml`), environment = `prod`; `send_default_pii: false`, no request body, and `Shared\Infrastructure\Monitoring\ErrorEventFilter` (`before_send`) drops what the app answers itself (`DomainException` 422/404, 4xx `HttpExceptionInterface`, `AccessDeniedException`, `AuthenticationException`, `UniqueConstraintViolationException` 409), strips headers, cookies, query string and user from the rest, and replaces the message of a DBAL or HttpClient exception (SQL parameters, remote answers) with its class (`ExceptionMessageScrubber`); `ErrorEventFilterGuardTest` fails when a `kernel.exception` listener is not listed with the exceptions it turns into a 4xx, each of which the filter must drop; tests use `FakeErrorTransport` (records only while `SENTRY_DSN` is non-empty). **Browser side**: the same DSN (read by Twig globals `sentry_dsn`/`sentry_release` from `SENTRY_DSN`/`SENTRY_RELEASE`) reaches the page as `data-sentry-dsn`, `data-sentry-release` and `data-sentry-environment` on `<html>` (only when the DSN is non-empty); `assets/app.js` calls `startMonitoring` (`assets/vue/monitoring/index.ts`), which loads `@sentry/vue` through a dynamic `import()` (own lazy chunk, never requested without a DSN) with `dataCollection` off (no user, cookies, headers, bodies or query params), no tracing, no replay; `capture()` runs in the `vue:before-mount` error handler of every page app (global errors and unhandled rejections come from the SDK itself); the pure `beforeSend` and `beforeBreadcrumb` (`monitoring/filter.ts`, vitest) drop `ApiError`, `AbortError` and extension frames, keep only the URL without query string and only navigation and click breadcrumbs. Webpack emits source maps in production too (`/build/*.js.map`); GlitchTip needs them uploaded for the release, which `sh bin/upload-sourcemaps IMAGE:TAG` (after `make deploy`; `GLITCHTIP_URL`/`GLITCHTIP_ORG`/`GLITCHTIP_PROJECT`/`GLITCHTIP_TOKEN` in `.deploy.env`) does from the published image. Errors captured while the SDK chunk loads are queued and flushed once it is up; a failed chunk load is swallowed. Never send a test event to GlitchTip: tests mock the SDK. Server files live in `deploy/` (see `deploy/README.md`); the port is `APP_PORT`, reverse-proxy trust via `SYMFONY_TRUSTED_PROXIES`/`SYMFONY_TRUSTED_HEADERS` env. A new env var must be added to `deploy/.env.dist`: the `deploy-env` house rule (`make rules`) fails on any `%env()%` or `#[Autowire(env:)]` read without a `default` processor that is neither listed there nor in `rules.json` `envOutsideDeploy` (name → reason prod does not need it), and on any read var that `.env.dist` lists but the `REQUIRED_ENV` line of `docker/php/docker-entrypoint.sh` omits: the prod container refuses to start when one of those is empty.
