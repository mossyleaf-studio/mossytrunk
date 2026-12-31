---
name: verify-mossytrunk
description: Drive the real MossyTrunk back office (every page: orders, events, discounts, channels, designs, planning, products and stock, supplier orders, reports, accounting, settings) in a headless browser against an isolated local Docker stack, and prove a change with screenshots plus database rows. Use when a task needs to see a MossyTrunk change working, reproduce a UI bug, or walk a user path that the Playwright specs do not cover.
---

# Verify MossyTrunk

MossyTrunk is a Symfony app whose pages mount Vue components (no browser router, Turbo Drive between pages). You verify it by signing in as a fixture account on the local OIDC mock and driving the UI with Playwright.

Everything goes through one script, `.claude/skills/verify-mossytrunk/verify` (run it from anywhere in the repo). With no ticket given, it pins the Docker project `verify-mossytrunk` and the ports 21010 (app), 21011 (dev assets), 21012 (OIDC mock), 21013 (Postgres) on every command (for a ticket, see below), and refuses to run if the compose config would publish any other port. A run never touches Louis's own `mossytrunk` stack, its database or its ports. Do not call `docker compose` or `make` yourself for this stack: you would lose that isolation.

## Verify a ticket

When you verify a ticket, run every command from that ticket's worktree with `VERIFY_TICKET=<N>` (1 to 1099), and, when several reviewers look at the same ticket, your own `VERIFY_REVIEWER=<1 to 4>` (1 if not given):

```
VERIFY_TICKET=662 VERIFY_REVIEWER=2 .claude/skills/verify-mossytrunk/verify up
```

- The stack is the ticket's, `mossytrunk-ticket-<N>`, on ports `10000 + 10 × N` and up: +1 dev assets, +2 sign-in mock, +3 Postgres. A stack that already runs is used; `up` only starts what is missing, and recreates a container published on another port (the database volume is kept).
- One server, `php-verify`, serves every reviewer: reviewer R has the address on port +3+R and the database `app_verifyR`. Nobody waits for anybody, and `reset` or a journey changes your database only.
- The dev server writes to `public/verify/build`, so `make journeys` or `make gate` in the same worktree do not disturb you.
- Your evidence is in `.claude/verify-evidence/ticket-<N>/reviewer-<R>/`.
- `down` drops your database and leaves the stack running; a later `up` gives fresh fixtures. The stack ends with the ticket: `docker compose -p mossytrunk-ticket-<N> down -v --remove-orphans`.
- After a new commit or migration, run `up` again: it migrates and reloads your database.
- If the ticket's stack runs from another worktree, every command refuses and names both folders.

## Launch

```
.claude/skills/verify-mossytrunk/verify up
```

First run installs PHP and JS dependencies into the worktree (`vendor/`, `node_modules/`, `e2e/node_modules/`, all gitignored) and takes a few minutes. It then starts php, database, oidc and the webpack dev server, waits until the dev assets answer, migrates, and loads the fixtures (the Foundry story `ConventionSeasonStory`, workspace "Atelier Mousse"). Ready is the line `ready: http://localhost:21010`. The browser reaches `http://localhost:21010`, and its sign-in redirects stay on 21010 and 21012.

`verify reset` reloads the fixtures (a clean database in seconds). Run it before a journey that mutates data you will want again. Fixture dates are relative to today (events at -12 and +20 days) and order references carry a random suffix, so read them from the page or the database, never hard-code them.

## Doctor

```
.claude/skills/verify-mossytrunk/verify doctor
```

Read-only. Checks the four containers, that `/login` redirects to the OIDC mock on port 21012 with `redirect_uri` on port 21010, that the dev assets are served on 21011 and `public/build/entrypoints.json` (`public/verify/build/` for a ticket) points to them, and that the fixtures are loaded. Run it first, and whenever a page looks unstyled or blank. If it fails, run `verify up` again.

## Drive

```
.claude/skills/verify-mossytrunk/verify run <steps.mjs>
```

`run` starts a Playwright container on the project network with headless Chromium (French locale, as the specs). It signs in on the mock as `demo` (`VERIFY_ACCOUNT=autre` or `volume` for the other fixture workspaces), then imports your file, whose default export receives `{ page, shot, widths, fillDate, choose, app }`:

```js
export default async ({ page, shot }) => {
    await page.goto('/orders');
    await page.getByRole('button', { name: 'Nouvelle commande' }).click();
    await shot('modal-open');
};
```

- Write your file anywhere in the worktree (the container sees the repo at `/app`); `steps/` holds the ready-made journeys, one per feature.
- `shot(name)` saves a viewport screenshot and prints its path. The Symfony debug toolbar is blocked so it cannot cover buttons.
- `widths(name)` checks the page as it is now (a dialog may be open) at 390, 1024, 1280 and 1440 px: a full-page screenshot of each, and one line per kind of element that is cut, spills out of its box, runs over another, collapses to a few letters per line, ends in « … » with no `title`, scrolls sideways or wraps a short text. The measure is the layout spec's (`e2e/tests/support/measure.ts`). It only reports: decide which lines your change caused.
- `fillDate(group, 'YYYY-MM-DDTHH:mm')` types into a date field's segments (`'YYYY-MM-DD'` for a date-only field); `choose(combobox, nameOrRegex)` opens a select and picks an option.
- `data-test` is the test id attribute (`page.getByTestId('toast')`). Prefer roles and French labels, as `e2e/tests`.
- A failed step saves `NN-failure.png`, prints the error and exits 1. Browser console errors and HTTP 4xx/5xx are listed at the end (`browser log: clean` means none).

Every feature and how to reach it: [features/README.md](features/README.md). Each file in `steps/` is the journey of one feature: replay those of the features a change touches.

## Helpers

Every helper is executable and runs from anywhere in the repo:

| Helper | Use |
| --- | --- |
| `verify up` | install dependencies (first run), start the stack, migrate, load the fixtures; ends with `ready:` |
| `verify doctor` | read-only health check (containers, sign-in redirect, dev assets, fixtures); ends with `doctor ok` |
| `verify reset` | reload the fixtures |
| `verify run <steps.mjs>` | sign in and run a steps file in headless Chromium; `VERIFY_ACCOUNT=autre` or `volume` for another workspace |
| `verify journeys <steps files>` | replay journeys, each on fresh fixtures, then `down`: the gate's `journeys` step and `make journeys`. On the ticket's stack (reviewer 4) in a `ticket-<N>` worktree, else on the shared one, one run at a time. Exit 0 passed, 1 failed, 3 stopped by the file named in `GATE_STOP` |
| `verify sql '<query>'` | one psql query on the app database, rows as `a\|b` |
| `verify down` | remove the stack and its database (for a ticket: your database only); keeps the evidence |
| `drive.mjs` | what `verify run` executes: sign-in, `shot`, `widths`, `fillDate`, `choose`, the browser log |
| `widths.mjs` | the layout check behind `widths(name)` |
| `steps/<feature>.mjs` | one journey per feature file, the recipe of its "Driving it with verify" section |

With no ticket given, only one verify stack runs at a time: the project name and the ports are fixed. `verify up` takes that stack over for your worktree; when it serves another worktree, `run`, `reset`, `sql`, `doctor` and `down` refuse and name both folders. To work next to another reviewer, see "Verify a ticket".

## Evidence

Everything lands in `.claude/verify-evidence/<timestamp>/` (gitignored, never deleted by `down`): screenshots plus `log.txt` (browser errors, OK or the failure stack). A proof needs the action and the result: a screenshot before and after, plus the stored row from `verify sql '<query>'` (psql on the app database, read-only use). Look at the screenshots yourself. Exercise the real UI path, not the API or the console, so that a change to a form or a rule is what you see. `/api` answers 401 without the session cookie. The fake SumUp, Etsy and website gateways only exist in the e2e stack: never configure a real connected service here.

## Cleanup

```
.claude/skills/verify-mossytrunk/verify down
```

With no ticket, runs `docker compose down -v` for the `verify-mossytrunk` project only (containers, network, database volume). It leaves `vendor/`, `node_modules/` and the evidence folder. Stop nothing else; never kill processes by name.

## Gotchas

- This is the dev stack (`APP_ENV=dev`, HMR dev server), not the e2e stack: the browser sees the Symfony profiler pages and dev-mode slowness. Use `make e2e` for the full spec suite, outside this skill.
- `compose.verify.yaml` (next to this file) is verification scaffolding: it points `ACCOUNTS_URL` at the mock on the chosen port, installs JS dependencies with `npm ci` (the stock `npm install` rewrites `package-lock.json`) and lets the Playwright container resolve `localhost` to the host.
- The mock sign-in form is not an app page: field `username`, button `Sign-in`. Accounts `demo`, `autre`, `volume` are the fixture workspaces; any other name creates a new account.
- Mutating journeys change the database. After one, `verify reset` before the next.
