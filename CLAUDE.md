# MossyTrunk — project guide for Claude

Small-business management app. Module 1 = **Order Management** (products, events, orders, discount rules, imports from connected services, event profitability), then **Stock** (FIFO lots, inventory after events), **Supplier orders** (ordered → received into stock), **Designs** (declined onto formats, validated into products), **Planning** (event preparation: everything ready on the event's ready-by day = first day minus a margin, workspace default 3, per-event override; collection/design releases as dated backward steps; restocks of an event: a supplier to order from, minus its lead time), **Accounting** (URSSAF declarations, CSV export), **Commissions** (customers of custom work), **Sales channels** (markets/online shops with their own prices and orders, `docs/business/channels.md`) and connected services (SumUp, Etsy, the studio's own website: added per workspace in Paramètres, see `docs/business/imports.md`).
UI languages: **French and English** (see « Translations » below). URLs, code, commits: **English**.

**Business rules live in [`docs/business/`](docs/business/README.md)** — read the relevant page before touching a domain concept, and update it in the same commit when a rule changes.

## Code style

- **Never write comments** — no docblocks, no inline `//`/`#`, no `<!-- -->`, no `{# #}`. Clear code prevails: express intent through names, small methods and types. Only type-only PHPDoc the type system needs (generics/array shapes like `@return list<Product>`, `@implements`) is allowed.
- **Respect SOLID in every layer**, and check it on each change (fix a violation you touch rather than extend it):
  - **S**ingle responsibility: one reason to change per class — one use case per handler, one route per controller, one exception per file; logic shared by several classes goes into a small named service, not a private helper copied around or a class with extra public methods.
  - **O**pen/closed: add behaviour by adding a class (a controller, a handler, a connector tagged `app.sales_connector`, an exception subclass), not by growing an existing one with new methods or `switch`/`instanceof` branches.
  - **L**iskov: subclasses and implementations honour their parent's contract (a `SalesConnector` fake behaves like the real gateway; an exception subclass keeps its base's meaning).
  - **I**nterface segregation: small ports with only what their callers need (`SalesConnector` vs `AuthorizingConnector`); do not add methods to an interface for one implementation.
  - **D**ependency inversion: Domain and Application depend on interfaces they own (repositories, `Transaction`, `WorkspaceContext`, `SecretCipher`), Infrastructure implements them; inject dependencies, never instantiate services inside a class.

Generic Symfony conventions: see `AGENTS.md` (this file wins when they disagree — e.g. we run everything through Docker, not `symfony serve`).

## Stack

- Symfony, PHP (FrankenPHP), Doctrine ORM, PostgreSQL, ULIDs (`symfony/uid`, Doctrine `ulid` type).
- Vue 3 mounted by Symfony UX Vue (`vue_component()`), compiled by Webpack Encore. Front-end layers in `assets/vue/`: `presentation/`, `application/`, `infrastructure/`, `domain/`, import directions enforced by ESLint: [frontend.md](docs/guides/frontend.md#layers).
- Tests: PHPUnit (unit + functional, DAMA rollback per test), Playwright (e2e). PHPUnit reads the stub asset manifest of `tests/Fixtures/assets` (`ASSETS_DIR` in `.env.test`), so `make test-functional` needs no asset build; php-e2e sets its own `ASSETS_DIR`.

## Running things (always in Docker)

```bash
make up              # php + database + node (encore dev-server with HMR on :8081, serves /build) + mock mossyleaf accounts (:8092) → http://localhost:8080
make db              # create + migrate dev DB
make fixtures        # reset dev DB with mock data (Foundry story fixtures/Story/ConventionSeasonStory.php)
make migration       # doctrine:migrations:diff after mapping changes
make check           # while you code: style, types and tests of what the branch changed, nothing else (BASE=<commit> after a fix)
make gate            # before the pull request: what the branch changed, in full (types, tests of its folders, every mutant of its lines caught, its e2e specs and journey scripts, stock and order promises); CI checks the rest
make test            # PHPUnit (migrates test DB first); make test-unit / test-functional
make deptrac         # onion layer rules
make cs / make cs-fix # PHP-CS-Fixer (@Symfony + declare(strict_types=1) in every file)
make phpstan         # PHPStan level 10 (phpstan.dist.neon, Symfony/Doctrine/PHPUnit extensions), unused methods of src included — keep it at 0 errors
make e2e             # builds assets into public/build-e2e (ASSETS_DIR, so the dev watcher's public/build is untouched), then make e2e-run: boots php-e2e (APP_ENV=test, APP_DEBUG=0 with its cache cleared, fake SumUp/Etsy/Website gateways), prepares one database per lane and runs Playwright with `E2E_LANES` workers (default 6, 4 in CI, max 6), each test starting from the same database. It takes no lock and needs none: worktrees run it at the same time, each with its own COMPOSE_PROJECT_NAME and ports
docker compose exec php php bin/console …
```

Shared make targets (`common.mk`), CI and the PHPUnit config are synced from `~/Sites/mossyleaf-studio/toolchain`: change them there and run its `./sync`, never edit the copies here. `deptrac.yaml` (per-context layers) and, in `e2e/tests/support/`, `layout.ts` (the layout check), `measure.ts`, `focus.ts` and `focus-watch.ts` are mossytrunk's own: `.toolchain-own` lists them (the test files under their toolchain `.js` names), so `./sync` leaves them alone; edit them here.
Host ports overridable with `HTTP_PORT`, `DEV_SERVER_PORT` and `OIDC_PORT` (HMR dev-server; while it runs, `public/build/entrypoints.json` points to it, so pages need the `node` container up). Postgres exposed on `5433` (compose.override.yaml).

The release, deploy, production image, CI and exception tracking are in [`docs/guides/operations.md`](docs/guides/operations.md).

## Backend architecture (Onion per bounded context) — `src/`

One top-level folder per bounded context, with the onion layers inside: `src/<Context>/{Domain,Application,Infrastructure,Presentation}/` (namespace `App\<Context>\<Layer>`). Contexts: Commission, Product, Order, Stock, Design, Discount, Event, Planning, Purchasing, Sales, Accounting, Integration, Reporting (with the dashboard), Identity (users, workspaces, secrets, security, crypto), Reference and Shared (the shared kernel in `Shared/Domain`, and the technical code no context owns: `Transaction`, `WorkspaceContext`, `Translator`, `VuePage`, problem responses, HTTP, translation, Doctrine tooling). `src/Kernel.php` is the only file outside a context; `bin/rules_local.py` (`layout`) fails a file outside `src/<Context>/<Layer>/`. The sign-in code shared with the other mossyleaf apps is the Composer package `mossyleaf-studio/sign-in-bundle` (namespace `Mossyleaf\SignIn`), changed in its own repository: [security.md](docs/guides/security.md#shared-sign-in-code). Service connectors live in `Integration/Infrastructure/Connector/<Service>/`.

| Layer | Contains | May depend on |
|---|---|---|
| `<Context>/Domain/` | Entities (rich, **no setters**), value objects, domain services, repository **interfaces**, domain exceptions | nothing |
| `<Context>/Application/` | Use cases: `<UseCase>/{Command\|Query, Handler}` + read models; ports (e.g. `Integration\Application\SalesConnector`) | its own Domain, the Domain contexts its Domain may use, `Shared` |
| `<Context>/Infrastructure/` | Doctrine repositories (`Persistence/Doctrine/`), service connectors (`Integration/Infrastructure/Connector/<Service>/`: HTTP adapters, payload mappers, fakes) | Domain, Application |
| `<Context>/Presentation/` | `Api/` JSON controllers + request DTOs, `Web/` Twig shells | Application, Domain |

Enforced by `deptrac.yaml` (a layer per context for Domain and Application, one for Infrastructure, one for Presentation). Rules:
- **Bounded contexts** (`<Context>/Domain/`) own their entities. Another context is referenced by a ULID or by an immutable value of the shared kernel, never by its entity, except the Product dependencies below. `deptrac.yaml` has no `skip_violations`: a new cross-context import is a violation, fixed by moving the value to the kernel or passing an id.
- **Shared kernel** `Shared/Domain`: `Money`, `OptionalText`, `DateRange`, `BusinessTime`, `CostAllocation`, `CostLabel`, `DeclarationPeriodicity`, `Reference`, and the values several contexts exchange: `SellableItem`, `VariantLabel` (with `EmptyVariant`), `VariantRenaming`, `AppliedDiscount`, `CoveredUnits`, `DiscountAction`, `DiscountActionKind` (with `InvalidPercentage`), `OrderCharge`. It depends on nothing.
- **Allowed Domain dependencies** (each context also depends on `Shared`): Identity none; Reference, Accounting, Commission, Event, Discount, Integration, Purchasing: Identity (Reference for Purchasing); Product: Identity, Reference; Order: Identity, Reference; Sales, Design, Stock: Identity, Product; Planning: Identity, Purchasing; Reporting: Shared only.
- **Application dependencies**: a context's Application may use its own Domain, the Domain contexts its Domain may use, `Shared`, and nothing else, except the named allowances written in its `deptrac.yaml` ruleset entry beyond that (real cross-context use of another context's Application or Domain, frozen at today's edges: remove one when the code stops needing it, never add one; `Product.Application` uses no `Discount` or `Design` Domain).
- **Remaining entity dependencies on Product**: `Design` → `Category` (a format and a design are declined for a category), `Sales` → `Product` (a channel prices products), `Stock` → `Product` (stock items hold a product's units). `Planning` → `Purchasing\LeadTime` is a value, not an entity.
- Doctrine mapping = **attributes on Domain entities** (accepted trade-off: no separate persistence models).
- A reference to another bounded context is a plain ULID column, never a Doctrine relation; its database foreign key (name, `onDelete`, index) is declared as one row in `Shared\Infrastructure\Persistence\Doctrine\DeclaredForeignKeys`, so schema diffs stay empty and the constraint stays in PostgreSQL.
- Entities change state only through intention-revealing methods (`reprice()`, `addExpense()`…). Named constructors (`Product::create()`), private constructor if useful.
- Invariants throw subclasses of `App\Shared\Domain\Exception\DomainException` → returned as HTTP 422 `{detail}` by `Shared\Presentation\Api\DomainExceptionListener`. **One file per exception**: `<Context>/Domain/Exception/<Violation>.php` (`final class EmptyProductName extends InvalidProduct`, message built in the constructor, `throw new EmptyProductName()`), grouped under an abstract per-context base (`InvalidProduct`, `InvalidOrder`…). No static factory lists.
- Money = `App\Shared\Domain\Money` (integer cents). The API exchanges **cents** as integers.
- Handlers are plain invokable services (`__invoke(Command)`), **one use case each** (no extra public methods: a second use case is a second handler; logic shared by several handlers goes into a small Application service such as `DesignProduction`, `CategoryCreator`), called directly by controllers. They persist through repository interfaces and end with `App\Shared\Application\Transaction::saveChanges()` (Doctrine flush, to make the writes visible to the SQL read ports).
- **One invokable controller per route**: `<Context>/Presentation/Api/<UseCase>Controller.php` with `#[Route]` on the class and `__invoke()`; a new endpoint is a new file, never a new method on an existing controller. Shared route regexes live in `Shared\Presentation\RouteRequirement`, shared presentation helpers in small services (`Shared\Presentation\Web\VuePage`, `Integration\Presentation\Web\AuthorizationFlow`, `Integration\Presentation\Api\ConnectionPayload`).
- **One unit of work per request, one workspace lock**: `RequestTransaction` wraps every main request in one transaction (a safe request writes nothing, a handler never calls `flush()` or `wrapInTransaction()`), and writes of a workspace run one at a time under `WorkspaceLock` (nothing else in `src` takes an advisory lock or `FOR UPDATE`, except `PublicationLock` between catalogue publications): [backend.md](docs/guides/backend.md#unit-of-work-and-workspace-lock).
- **Orders record their figures on write**: a new mutation of an order ends by recording them, and lists and reports sum the recorded columns through SQL read ports: [backend.md](docs/guides/backend.md#recorded-order-figures).
- **Workspace scoping**: every aggregate root is created with a `Workspace` and every Doctrine repository query (a new one too) filters on `WorkspaceContext::current()` through `WorkspaceScope`: [security.md](docs/guides/security.md#workspace-scoping).
- **Secrets**: never return a plain key from the API, keep them through `WorkspaceSecrets`: [security.md](docs/guides/security.md#secrets).
- **No per-request state in services**: the `prod` image serves Symfony in FrankenPHP worker mode, one booted kernel for many requests, so a service keeps nothing per request in its properties (build per-call objects with `new`, or implement `ResetInterface`): [operations.md](docs/guides/operations.md#production-image-ci-and-exception-tracking).
- **Sign-in = mossyleaf accounts**, no password, sign-up or invitation here, and Symfony Security stays out of the Domain: [security.md](docs/guides/security.md#accounts-and-sign-in).
- A reference (order, supplier order, product) comes from `ReferenceGenerator`, never built by hand; a connected service lives only in `Integration/Infrastructure/Connector/<Service>/`: [backend.md](docs/guides/backend.md#references).

## Translations

- Language resolution and preference: `docs/business/accounts.md` (A12). `Shared\Presentation\LocaleListener` sets the request locale; `Identity\Domain\Language` lists the languages.
- **Never hardcode a user-visible string.** Vue: `const { t } = useI18n()` (vue-i18n, composition API) with keys `<namespace>.<path>` from `assets/vue/i18n/<locale>/<namespace>.json` (auto-loaded, same keys in every locale); outside components `import { t } from '../i18n/index.ts'`. Plurals with pipes (French counts 0 as singular). Formatters follow the language (`useMoney`, `useDate`, `intlLocale()` in `assets/vue/i18n/locale.ts`) — never hardcode `fr-FR`.
- Backend: Symfony translator, ICU files `translations/<domain>+intl-icu.<locale>.yaml` — `exceptions` (domain exceptions pass a key + parameters to `DomainException`, translated by `DomainExceptionListener`), `pages` (titles given to `VuePage`), `messages`; validator messages are keys in `translations/validators.<locale>.yaml`. Domain/Application stay free of translated text: they carry keys or codes.
- Playwright runs with a French browser (`locale: 'fr-FR'`), so specs look French texts up.
## Guides

Read the guide before touching its area (plain links, not imports: open one only when the ticket needs it).

| You touch | Read first |
|---|---|
| a handler, repository, controller, transaction, lock, reference, order figures or a connected service (`src/`) | [`docs/guides/backend.md`](docs/guides/backend.md) |
| sign-in, users, workspaces, workspace scoping or secrets | [`docs/guides/security.md`](docs/guides/security.md) |
| a page, component, form, table, style or composable (`assets/vue/`, `templates/`) | [`docs/guides/frontend.md`](docs/guides/frontend.md) |
| a test, fixture or story, the CRAP, mutation, house-rule or timing checks | [`docs/guides/testing.md`](docs/guides/testing.md) |
| the Dockerfile, production image, CI, release, exception tracking or deploy | [`docs/guides/operations.md`](docs/guides/operations.md) |
| a business rule of a domain concept | [`docs/business/`](docs/business/README.md) |

## Testing

- **Tests first**: write the tests of a change before the code, run them and see them **fail** for the expected reason (missing behaviour, not a typo or setup error); only then write the code that makes them pass.
- **One test per rule**, at the lowest layer that can see it: a handler test needs an effect of its own, a browser test a journey or something only a browser shows ([testing.md](docs/guides/testing.md#testing-expectations)).
- PHPStan runs at **level 10** on `src`, `tests` and `fixtures`: no `mixed` leaks — narrow with `instanceof`/`is_*`, type arrays with shapes (`array{…}`, `list<…>`), read decoded JSON in tests through `tests/Support/Json`. Ignores live in `phpstan.dist.neon` only (never inline).
- Every `src` method keeps a CRAP score ≤ 10 and the other limits of `make rules`, `make crap` and `make mutation-changed` hold: [testing.md](docs/guides/testing.md#testing-expectations).

## Git

One commit per feature, conventional messages. No co-author lines.

## Exploring in one call

A question that takes several searches, SQL reads, console commands, PHPStan or PHPUnit runs goes through the `code-mode` skill ([SKILL.md](.claude/skills/code-mode/SKILL.md)): one Node script runs them in parallel and prints only the answer.

## Verification

The `verify-mossytrunk` skill ([SKILL.md](.claude/skills/verify-mossytrunk/SKILL.md)) drives the app the way a user does and captures proof.

- **Use**: before saying a change works, drive the feature it touches with the matching file in `.claude/skills/verify-mossytrunk/features/`.
- **Update**: `features/` lists every feature and every way to reach it. A change that adds, removes, renames or moves anything the user sees or clicks updates it in the same commit.
