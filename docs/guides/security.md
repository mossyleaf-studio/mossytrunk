# Security guide

Read it before touching sign-in, users, workspaces, workspace scoping or secrets.

## Accounts and sign-in

- Users (`Identity\Domain\User`) belong to one `Workspace`. **Sign-in = mossyleaf accounts** (Authentik at `accounts.mossyleaf.studio`, project `~/Sites/mossyleaf-studio/accounts`, shared with MossyDew): no password, sign-up or invitation here. Accounts are invited in Authentik and need its `mossytrunk` group. `/login` redirects there (OIDC code flow + PKCE, `OidcSingleSignOn`), `/login/check` (`AccountsAuthenticator`) exchanges the code, reads userinfo and runs `SignInHandler`: user found by `accountId` (OIDC `sub`), else an existing user with the same email is linked when the account's `email_verified` claim is true (keeps their workspace), else a new user joins the workspace named by the `mossytrunk_workspace` claim (Authentik user attribute set by `make invite … WORKSPACE=…`) only if an invitation opened it (`Workspace::openForInvitation`, flag `invited`); otherwise it is opened through `WorkspaceOpening`, and a name already held by a personal workspace is refused (`WorkspaceNameTaken`), or without it opens a workspace of their own named after them (`name` claim, else email). Config: `ACCOUNTS_URL`, `OIDC_*` env vars; signing out also ends the mossyleaf session (`SignOutOfAccounts`).
- Dev and e2e use a mock OIDC server (`oidc` service, http://localhost:8092): type a fixture account (`demo`, `autre`, `volume`) or any name plus claims `{"email": "…"}` for a new account. PHPUnit uses `Tests\Support\FakeAccounts` (`https://accounts.test`).
- Symfony Security stays out of the Domain: `Identity\Infrastructure\Security\SecurityUser` wraps the domain user (identifier = its ULID), `UserProvider` loads it. Session firewall with the `AccountsAuthenticator` (sessions stored in PostgreSQL table `sessions` by `PdoSessionHandler` on the Doctrine connection, so deploys keep users signed in; the session is saved after the request transaction ends, so a failed request rolls back its writes and keeps the session), remember-me always on, CSRF-protected logout on `/logout`.
- `/login` only renders a page (Vue `LoginPage` with `AuthLayout`) when a sign-in failed: the reason and a retry button; the signed-in user is exposed to `AppLayout` through `#app-session` (`composables/useSession.ts`, with `accountsUrl` for the « Gérer mon compte mossyleaf » link).
- The JSON API uses the session cookie: `/api` answers 401 when signed out (`composables/http.ts` then goes to `/login`) and `SameOriginGuard` rejects cross-site writes, on the decoded path like the router (`/%61pi/…` is `/api/…`).

## Shared sign-in code

- `sign-in/` (namespace `Mossyleaf\SignIn`, its own line in `composer.json` and `config/services.yaml`) is the copy of the sign-in code shared by mossytrunk, mossydew, website and mossy-meal: `Application/` (`SignIn`, `SingleSignOn`), `Infrastructure/` (`AccountsClient`, `AccountsConfiguration`, `AccountsSession`, `AccountsSignIn`, `OidcSingleSignOn`, `SignInAttempts`), `Presentation/` (`LoginCheckController`, `LogoutController`, `SignOutOfAccounts`, `SameOriginGuard`, `ApiPreload`). **Change it in `~/Sites/mossyleaf-studio/toolchain/files/sign-in/`**, then sync: `sync --check` fails on an edited copy.
- It never uses an `App` class (`deptrac.yaml`: the `SignIn.*` layers only see each other). An app gives it the `OIDC_*` env vars and the messages `login.failed`, `login.expired` and `problem.cross_origin.*`.
- What depends on the app stays in `src`: `AccountsAuthenticator`, `UserProvider`, `SignInHandler`, `LoginController`, `AuthenticationEntryPoint`. `SignIn` carries every claim an app reads, and each `SignInHandler` picks its own: here `name`, `workspace` and `emailVerified`, never `username`, `timezone` or `groups`.

## Workspace scoping

- **Workspace scoping**: every aggregate root (Product, ProductType, Event, DiscountRule) is created with a `Workspace` (`Order` takes its event's). Every Doctrine repository query filters on `WorkspaceContext::current()` (Application port, `SecurityWorkspaceContext` reads the signed-in user) through `Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope` (`restrict()` a query builder, or `get`/`findBy`/`findOneBy`/`count`) — a new repository method must too. Unique constraints are per workspace.
- **A new reader gets a row**: every public reading method under `src/<Context>/Infrastructure/Persistence/` of a class that injects `WorkspaceScope` or `WorkspaceContext` is a row of `tests/Functional/Identity/Application/WorkspaceFiltersTest.php`, named `Class::method`: arrange its data in « Atelier A », read it in the closure (which runs as « Atelier B »), and return something empty (`null`, `[]`, `0`, `false`) when nothing is found. Each row reads twice: hidden, then visible with the filter neutralised by the test-only code of `tests/Support/WorkspaceFilters/` (`sql` turns `workspace_id = ?` into a condition that always holds; `owner` makes the current workspace Atelier A, for checks done in PHP such as `WorkspaceScope::find`). `make rules` fails a reader without a row (`workspaceReaders` in `rules.json` lists the exceptions with their reason).
- **Raw SQL** that reads a table owning a `workspace_id` column contains `workspace_id = :workspace`; `make rules` fails it otherwise (`workspaceSql` in `rules.json` lists the exceptions with their reason).

## Secrets

- **Secrets**: workspace secrets go through `Identity\Application\Workspace\WorkspaceSecrets` (`keep`/`reveal`/`forget`, named `SecretName::of($service, $field)` → `sumup_api_key`, `etsy_refresh_token`…) and are encrypted by `SodiumSecretCipher` with `APP_ENCRYPTION_KEY` (dev/test keys in `.env.dev`/`.env.test`, prod via the secrets vault; `app:encryption:generate-key`). Never return a plain key from the API.

## Fixture accounts

- Fixtures sign in on the mock as account `demo` (`demo@mossytrunk.local`, workspace « Atelier Mousse ») or `autre` (`autre@mossytrunk.local`, « Autre atelier »).
