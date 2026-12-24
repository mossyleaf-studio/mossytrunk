# MossyTrunk — running on a server

This folder is all a server needs: `compose.yaml` runs the app image (FrankenPHP, assets built in), a PostgreSQL 19 database (18 on a server installed before it, until [upgraded](#upgrade-to-postgresql-19)) and Gotenberg, which turns quotes and invoices into PDF. No source checkout, no PHP or Node on the host.

## Prerequisites

- Docker Engine with the Compose plugin (`docker compose version`).
- A [mossyleaf accounts](../../accounts/deploy/README.md) server (Authentik) with the `mossytrunk` OIDC application: people sign in there.
- A reverse proxy (Caddy, nginx, Traefik…) that terminates HTTPS and forwards to the port you choose below.

## First install

```bash
mkdir -p ~/mossytrunk && cd ~/mossytrunk
# copy compose.yaml, .env.dist and README.md here (`make deploy-files DEPLOY_HOST=user@server` from a dev machine does it)
cp .env.dist .env
chmod 600 .env
```

Fill `.env`:

| Variable | Value |
|---|---|
| `IMAGE` / `TAG` | Image to run, e.g. `docker.io/injust/mossytrunk` / `latest` or a commit tag |
| `APP_PORT` | Host port the app listens on (the proxy targets it) |
| `APP_BIND` | `0.0.0.0` when the proxy is on another machine, `127.0.0.1` when it runs on this server |
| `TRUSTED_PROXIES` | Who may set `X-Forwarded-*`: the proxy IP/CIDR (e.g. `203.0.113.10`), `private_ranges`, or `REMOTE_ADDR` (trust whoever connects — only when a firewall lets nothing but the proxy reach `APP_PORT`) |
| `DEFAULT_URI` | Public URL, e.g. `https://mossytrunk.example.com` (used for links generated outside a request) |
| `APP_SECRET` | `openssl rand -hex 32` |
| `APP_ENCRYPTION_KEY` | `openssl rand -base64 32` (encrypts the per-workspace API keys, e.g. SumUp, entered in the settings page) |
| `POSTGRES_PASSWORD` | `openssl rand -hex 24` (`POSTGRES_DB` / `POSTGRES_USER` can stay `app`) |
| `POSTGRES_MAJOR` | `19` on a new server (as in `.env.dist`). A server that already has PostgreSQL 18 data has no such line: only [the upgrade](#upgrade-to-postgresql-19) writes it |
| `OIDC_CLIENT_SECRET` | Client secret of the `mossytrunk` application in mossyleaf accounts (`MOSSYTRUNK_CLIENT_SECRET` in its `.env`) |
| `SENTRY_DSN` | Optional, empty = exception tracking off. The DSN of the project in GlitchTip (`glitchtip/README.md` of the server configuration repo (`duprat-cloud`, private)); the release reported is `TAG`, the environment `prod` |
| `ACCOUNTS_URL` | Optional, defaults to `https://accounts.mossyleaf.studio`; the `OIDC_*_URL` endpoints derive from it (override `OIDC_TOKEN_URL`/`OIDC_USERINFO_URL` to reach Authentik through an internal URL) |

Never change `APP_SECRET`, `APP_ENCRYPTION_KEY` or `POSTGRES_PASSWORD` after the first start: sessions, stored API keys and the database depend on them. Keep a copy of `.env` with your backups.

## Start

```bash
docker compose pull
docker compose up -d
docker compose logs -f app
```

On every start the container first checks that `APP_SECRET`, `APP_ENCRYPTION_KEY`, `OIDC_CLIENT_SECRET` and `DEFAULT_URI` are set: when one is empty or missing it exits 1 (with `restart: unless-stopped` it restarts in a loop) and logs `NAME is empty: set it in the server's .env (deploy/.env.dist lists every variable).` for each one (`docker compose logs app`). Then the app waits for the database, runs pending migrations, warms the cache, then serves HTTP on `APP_PORT`.

`GET /health` answers 200 when the database answers and 503 otherwise (no data, no sign-in); the image's `HEALTHCHECK` calls it, so `docker compose ps` shows the app as `healthy` once it is up.

## Accounts

There is no sign-up, password or invitation in MossyTrunk: people sign in with their mossyleaf account. To let someone in, invite them in mossyleaf accounts with the `mossytrunk` group (`make invite EMAIL=… NAME=… GROUPS=mossytrunk WORKSPACE="Atelier Mousse"` in `accounts`). Their first sign-in creates their MossyTrunk user in the workspace named by `WORKSPACE` (the `mossytrunk_workspace` claim; they join the workspace an invitation opened under that name, which is opened if none exists; a name already used by someone's personal workspace is refused at their first sign-in). Invited without `WORKSPACE`, they get a new workspace of their own, named after them. The claim only counts on the first sign-in: moving an existing user to another workspace is not possible.

Users created before mossyleaf accounts keep their workspace and all its data: the first time they sign in with an account that has **the same email**, MossyTrunk links it to them, provided the account's `email_verified` claim is true. So invite every existing user with the email they already use here (`docker compose exec -T database psql -U app app -c 'select email from app_user where account_id is null'` lists those not linked yet).

## PDF converter

The `gotenberg` service (`gotenberg/gotenberg`, `-libreoffice` image, version pinned in `compose.yaml`) makes the PDFs of quotes and invoices. It is new: the first `make deploy` pulls it (about 390 MB to download, 900 MB on disk) and starts it, with no manual step and no variable to set. It may use 768 MB of memory at most, stops LibreOffice after 5 minutes without a conversion, and sits on an internal network only the app shares: no published port, no internet access. The app starts and stays healthy without it; only generating and previewing a document then say the converter is unavailable.

After a version change, list its fonts again (`docker compose run --rm --no-deps --entrypoint fc-list gotenberg : family`) and update `src/Commission/Infrastructure/Document/server-fonts.txt`, which names the fonts a template can use without a warning.

## Shop of the studio's website

MossyTrunk reads the orders of the website's shop itself and publishes its catalogue to it (« Paramètres › Services connectés › Ajouter un service › Site web », then « Publier le catalogue » on its row): nothing to set in `.env`.

- **Network**: the app container must reach the website's **public https address** (`https://mossyleaf.studio`, port 443, through public DNS). A private, loopback or internal address is refused on purpose, also when both applications run on the same server: type the public address, never an internal Docker name. Check from the server: `docker compose exec app curl -s -o /dev/null -w '%{http_code}\n' https://mossyleaf.studio/integrations/orders` prints `401` (or `404` while the website has no token), not a timeout.
- **Token**: the value of `MOSSYTRUNK_TOKEN` in the website's `.env`, typed in the settings page (kept encrypted with `APP_ENCRYPTION_KEY`).
- **Payment fee**: the website does not report the fee SumUp takes on online payments. In « Canaux de vente », create an « En ligne » channel linked to the service « Site web » and give it a cost per order of **2.5 %** (« Frais par commande »): it stands in for that fee on every imported order.

## Reverse proxy

The app speaks plain HTTP. The proxy must forward `Host` and the `X-Forwarded-For`, `X-Forwarded-Proto` and `X-Forwarded-Host` headers, and its IP must match `TRUSTED_PROXIES`; otherwise the app thinks it is served over HTTP and rejects form and API submissions from the HTTPS origin.

Caddy:

```caddyfile
mossytrunk.example.com {
    reverse_proxy app-server:8080
}
```

nginx:

```nginx
server {
    listen 443 ssl;
    server_name mossytrunk.example.com;

    location / {
        proxy_pass http://app-server:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-Host $host;
    }
}
```

The self-hosted exception tracker (GlitchTip, its own compose project behind the same proxy) serves several apps: see `glitchtip/README.md` of the server configuration repo (`duprat-cloud`, private).

## Update / rollback

`main` only takes pull requests (a ruleset refuses direct pushes, allows squash merges only and requires the CI `gate` job, which runs the full test suite on the pull request); a push to `main` only warms the build cache ([`main.yml`](../.github/workflows/main.yml)). `make release` tags up-to-date origin/main `vYYYY.MM.DD.HHMM` and pushes the tag; its run builds the image and publishes `docker.io/injust/mossytrunk:<tag>` and `:latest` ([`release.yml`](../.github/workflows/release.yml)). `make deploy` refuses an image that is not published, so only tested releases reach the server. The image is public: the server pulls it without `docker login`.

From a dev machine, once the Actions run for the tag is green:

```bash
make deploy      # defaults to DEPLOY_HOST=debian@duprat.cloud DEPLOY_DIR=/mnt/mossytrunk REMOTE_DOCKER="sudo -n docker"; override them for another server
```

It writes `IMAGE` and `TAG` (the release tag on HEAD, else the short commit; override with `TAG=<tag>`) into the server `.env`, pulls the image and restarts the app. By hand on the server:

```bash
TAG=<tag> docker compose pull app && TAG=<tag> docker compose up -d
```

`latest` is the most recent release; rolling back means starting a previous tag. Migrations only move forward: restore a backup before rolling back across a schema change.

After `make deploy`, check that production serves pages, anonymously and read-only (curl GET only, no sign-in):

```bash
bin/smoke-prod https://mossytrunk.mossyleaf.studio
```

It checks that `/health` answers 200, `/login` redirects to the mossyleaf accounts sign-in (`/application/o/authorize`, or another host than the app), `/` redirects to `/login`, and that every CSS and JS file listed in `/build/entrypoints.json` answers 200. It prints each check and retries the whole set for about 60 s (12 tries, 5 s apart; `SMOKE_TRIES` and `SMOKE_DELAY` override them) while the container migrates and warms up. On a persistent failure it names the failing check, exits 1 and prints `make deploy TAG=<previous v* tag>` to roll back. Its test (`python3 -m unittest tests/test_smoke_prod.py`, a stub server) is not part of `make rules-test`.

## Upgrade to PostgreSQL 19

A server whose `.env` has no `POSTGRES_MAJOR` runs PostgreSQL 18, and `make deploy` leaves it there. To move its data to 19, once, after a `make deploy` of a release that holds this section:

```bash
sh deploy/upgrade-postgres.sh upgrade     # from a dev machine, over ssh (DEPLOY_HOST, DEPLOY_DIR, REMOTE_DOCKER, same defaults as make deploy)
```

It pulls the 19 image, stops the app, counts the rows of every table, dumps the database to `before-19-<date>.dump` in the server's folder, restores it into a new volume (`database_data_19`), counts again, writes `POSTGRES_MAJOR=19` in `.env` and starts the app. The 18 volume (`database_data`) is only read. A step that fails, row counts that differ included, starts PostgreSQL 18 and the app again.

**Downtime**: the app is down from its stop to the end, 20 seconds with the fixtures on a laptop; plan a few minutes.

**Check the result**: the command prints the row count of every table and ends with `identical on PostgreSQL 19`, then `Upgraded to PostgreSQL 19`. Then:

```bash
bin/smoke-prod https://mossytrunk.mossyleaf.studio                        # from a dev machine
docker compose exec -T database psql -U app app -c 'show server_version'  # on the server: 19.x
```

**Going back to 18**:

```bash
sh deploy/upgrade-postgres.sh rollback
```

**Everything written since the upgrade is lost**: 18 starts with the data it had when the app was stopped. The command first dumps the 19 database to `after-19-<date>.dump`, which is not restored anywhere. When that dump fails, the command says so and goes back anyway: those writes are then only in the `database_data_19` volume, which the next upgrade deletes.

The command's test (`python3 -m unittest tests/test_upgrade_postgres.py`, a stub `docker`) is part of `make rules-test`.

With `POSTGRES_MAJOR=19` set by hand while the data is still in 18, the `database` container refuses to start (and so does the app) instead of serving an empty database: remove the line. Once 19 has proved itself, delete the dumps; to drop the way back too, `docker run --rm -v mossytrunk_database_data:/old postgres:19-alpine rm -rf /old/18`.

## Operations

Exceptions of the app (unhandled ones and `error` logs) go to GlitchTip when `SENTRY_DSN` is set: setup in `glitchtip/README.md` of the server configuration repo (`duprat-cloud`, private). The container only checks the four required variables, `SENTRY_DSN` can stay empty.

```bash
docker compose ps
docker compose logs -f app
docker compose exec -T database pg_dump -U app app | gzip > backup-$(date +%F).sql.gz
gunzip -c backup.sql.gz | docker compose exec -T database psql -U app app
docker compose down            # stop, data kept
docker compose down -v         # stop and DELETE the database
```

### Hourly publication of the catalogue to the website

Without it, the shop's stock only changes on a click on « Publier le catalogue ». Add this line to the crontab of the user who deploys (`crontab -e`), replacing `WORKSPACE_NAME` with the name of the workspace that holds the shop:

```cron
0 * * * * cd /mnt/mossytrunk && sudo -n docker compose exec -T app php bin/console app:catalogue:publish website --workspace="WORKSPACE_NAME" >> "$HOME/publish-catalogue.log" 2>&1
```

Each run imports the website's sales, then publishes the catalogue (`docs/business/website-import.md`, W21). Its output, successes and failures, goes to `~/publish-catalogue.log`. A failure also reaches GlitchTip when `SENTRY_DSN` is set; when the command cannot start at all (container stopped, `sudo` refused), only the log says it. An order waiting to be linked, without event or unreadable does not stop a run: its reference is printed and the website keeps its units off sale until you import the sales in MossyTrunk and sort it out. Only an unreadable order without an id makes every run fail, with nothing published: check the orders on the website.

### Audit of stock and order figures

```bash
sh deploy/audit-figures.sh            # on the server over ssh (DEPLOY_HOST, DEPLOY_DIR, REMOTE_DOCKER, same defaults as make deploy)
sh deploy/audit-figures.sh --local    # on the dev stack of the current checkout
```

It sends `deploy/audit-figures.sql` to psql in the `database` container, wrapped in `BEGIN TRANSACTION READ ONLY;` … `ROLLBACK;` with `PGOPTIONS='-c default_transaction_read_only=on'`, so it writes nothing. It prints a CSV (`promise, workspace, reference, variant, recorded, expected`, amounts in cents), one row per broken promise, and exits 0 when no row came back, 1 when at least one did, 2 when the check could not run (ssh refused, container down, SQL error).

| `promise` | Broken when |
|---|---|
| `stock lot` | a lot has a quantity below 1, or remaining outside 0..quantity (K3, K5) |
| `stock lots` | the remaining units of the lots differ from `max(on hand, 0)` |
| `stock in-out` | on hand differs from the lots' quantities minus the units of order lines and supplies (variants matched like `VariantLabel::same`) |
| `order subtotal` | the recorded subtotal differs from the sum of the lines |
| `order discounts` | the recorded discount total differs from the sum of the applied discounts |
| `order total` | the recorded total differs from lines − discounts + shipping (O21) |
| `order line shares` | the lines' discount shares do not add up to the applied discounts (O20) |
| `order cost of goods` | the recorded cost differs from the sum of the lines' costs, unknown counting 0 (O19) |
| `order supplies cost` | the recorded cost differs from the sum of the supplies' costs |
| `order channel costs` | the recorded costs differ from the sum of the channel charges plus the postage |

`stock in-out` skips every item an inventory ever counted: the database keeps no movement log, and a count, an order explained by a count or an order deleted after one (K14, K17, K20) cannot be replayed from the rows. Those items still go through `stock lot` and `stock lots`. A product that gained or lost variants (K1) can show a `stock in-out` row, because its past lines keep the old variant label.

The SQL cannot tell whether an imported order's total is what the service charged (I8): that lives at the service. Check an order with `app:orders:settle-charge <reference> --workspace=<name> --dry-run`, which reads the service (GET only) and writes nothing.
