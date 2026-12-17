# GlitchTip — exception tracking for MossyTrunk

[GlitchTip](https://glitchtip.com) is the open source, self-hosted receiver of the Sentry SDK that MossyTrunk reports to. It runs as its own compose project, next to the app on the same server, never in the app's `compose.yaml`: stopping or upgrading one does not touch the other.

`compose.yaml` runs three containers: `web` (GlitchTip 7 is one process that serves HTTP, ingests events and runs its scheduled tasks and notifications: there is no separate worker), its own PostgreSQL 18 and its own Valkey. Image versions are pinned; to upgrade, change the tag, read GlitchTip's release notes, then `docker compose pull && docker compose up -d` (migrations run at start).

## First install

```bash
mkdir -p /mnt/glitchtip && cd /mnt/glitchtip
# copy compose.yaml, compose.override.yaml, .env.dist and README.md here
cp .env.dist .env
chmod 600 .env
```

Fill `.env`:

| Variable | Value |
|---|---|
| `GLITCHTIP_DOMAIN` | Public URL, e.g. `https://glitchtip.mossyleaf.studio` (links in emails) |
| `GLITCHTIP_BIND` / `GLITCHTIP_PORT` | Host address and port the proxy targets; `127.0.0.1` when the proxy runs on this server. Pick a port the app does not use (the app's `APP_PORT` is 8080) |
| `SECRET_KEY` | `openssl rand -hex 32` |
| `POSTGRES_PASSWORD` | `openssl rand -hex 24` |
| `DEFAULT_FROM_EMAIL` | Sender of the notifications: the address verified in Resend for the app (`noreply@mossytrunk.duprat.cloud`) |
| `EMAIL_URL` | The same Resend SMTP settings as the app: `smtp+tls://resend:<resend api key>@smtp.resend.com:587` (`+tls`: Resend requires STARTTLS on 587, which plain `smtp://` does not start) |
| `ENABLE_USER_REGISTRATION` / `ENABLE_ORGANIZATION_CREATION` | Keep `false`: the first account can still be created while GlitchTip has no user |

Never change `SECRET_KEY` or `POSTGRES_PASSWORD` after the first start.

```bash
docker compose pull
docker compose up -d --wait
docker compose logs -f web
```

## Reverse proxy

On duprat.cloud the shared Caddy (`/mnt/proxy`) reaches the apps over the external `web` network. `compose.override.yaml` drops the host port and joins `web` with the alias `glitchtip`, like the apps' overrides. In `/mnt/proxy/conf/Caddyfile`:

```caddyfile
glitchtip.mossyleaf.studio {
	import app glitchtip:8000 20MB
}
```

then `sudo docker exec caddy caddy reload --config /etc/caddy/Caddyfile`. `*.mossyleaf.studio` already resolves to the server. The app reaches GlitchTip through this public https address (the DSN).

## Sign-in with mossyleaf accounts

GlitchTip signs in through mossyleaf accounts (OIDC application `glitchtip` of the accounts blueprint, open to `authentik Admins`). One client secret, generated on the server, sits in two places: `GLITCHTIP_CLIENT_SECRET` (with `GLITCHTIP_URL=https://glitchtip.mossyleaf.studio`) in `/mnt/mossyleaf-accounts/.env`, and `/mnt/glitchtip/.oidc-client-secret` (mode 600). The provider is registered once in GlitchTip:

```bash
sudo docker compose exec -T -e OIDC_SECRET="$(cat .oidc-client-secret)" web python manage.py shell -c '
import os
from allauth.socialaccount.models import SocialApp
SocialApp.objects.update_or_create(provider="openid_connect", provider_id="mossyleaf", defaults=dict(name="mossyleaf", client_id="glitchtip", secret=os.environ["OIDC_SECRET"], settings={"server_url": "https://accounts.mossyleaf.studio/application/o/glitchtip"}))'
```

The login page then offers « mossyleaf ». While GlitchTip has no user, the first sign-in creates the account; afterwards `ENABLE_USER_REGISTRATION=false` refuses new accounts.

## First admin and project

1. Open `GLITCHTIP_DOMAIN` and sign in with « mossyleaf »: the first account is the admin.
2. Create an organization (`ENABLE_ORGANIZATION_CREATION=false` only blocks creation by users other than the first; set it to `true` for this step if GlitchTip refuses, then back to `false` and `docker compose up -d`).
3. Create a project « MossyTrunk » (platform: Symfony / PHP) and copy its DSN (Project settings › Client Keys).
4. Put it in the app's `.env` (`/mnt/mossytrunk/.env` on the server): `SENTRY_DSN=https://<key>@glitchtip.mossyleaf.studio/1`, then `docker compose up -d --force-recreate app` in the app's folder. The DSN is a write-only ingest key, not a login.
5. In the project's alert settings keep « email on new issue » so a first 500 reaches you.

The browser reports to the same project with the same DSN (a DSN only accepts events): the page carries it, the release and the environment as `data-sentry-*` attributes of `<html>`, and `assets/app.js` loads `@sentry/vue` (a lazy chunk) only when the DSN is not empty. It reports uncaught errors, unhandled rejections and the Vue errors of every page app; `assets/vue/monitoring/filter.ts` drops `ApiError`, `AbortError` and browser-extension frames, and strips query strings, cookies, headers, request data, user and every breadcrumb but navigations (without their query string) and clicks. No tracing, no session replay. Production builds emit source maps next to the scripts (`/build/*.js.map`). GlitchTip does not fetch them from the web: after `make deploy`, `sh bin/upload-sourcemaps docker.io/injust/mossytrunk:<tag>` uploads the scripts and maps of the image as the release `<tag>` (it creates the release, then posts each `~/build/<file>` to GlitchTip's release files API). It needs an auth token with `project:releases` scope (Profile › Auth Tokens) in `.deploy.env` as `GLITCHTIP_TOKEN`, with `GLITCHTIP_URL`, `GLITCHTIP_ORG` (organization slug) and `GLITCHTIP_PROJECT` (project slug).

An empty `SENTRY_DSN` turns tracking off, server and browser. The release is the app's image `TAG` and the environment `prod`; events never carry cookies, headers, query strings, request bodies or users, and `DomainException` answers (422/404), 401 and 403 are not reported.

## Check it

After the DSN is in place, send a test event from the app's folder on the server and look for the issue in the project:

```bash
docker compose exec app php -r 'require "vendor/autoload.php"; \Sentry\init(["dsn" => getenv("SENTRY_DSN")]); \Sentry\captureMessage("GlitchTip check"); \Sentry\flush();'
```

## Operations

```bash
docker compose ps
docker compose logs -f web
docker compose exec -T postgres pg_dump -U glitchtip glitchtip | gzip > backup-$(date +%F).sql.gz
docker compose down            # stop, data kept
docker compose down -v         # stop and DELETE the issues
```

Retention is GlitchTip's default (90 days); lower it with `GLITCHTIP_RETENTION_DAYS` in `compose.yaml` if the disk fills.
