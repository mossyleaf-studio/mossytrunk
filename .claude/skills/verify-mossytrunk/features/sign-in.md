# Sign in, sign out and the frame

Every page shares one frame (left menu, account block, language). Sign-in goes through mossyleaf accounts; locally that is a mock OIDC server.

## Sub-features

- `sign-in`: opening any page signed out goes to the mock, then back to the page; `/` lands on the Carnet de bord.
- `mock-form`: the mock's form (field `username`, optional `claims` box, button "Sign-in"): `demo`, `autre`, `volume` are fixture accounts, any other name creates a new account (claim `mossytrunk_workspace` joins the workspace an invitation opened with that name, or opens it; a name already held by a personal workspace is refused; claim `email_verified: true` is needed to link a user from before accounts by email).
- `login-error`: when sign-in fails, `/login` shows heading "Connexion", the intro "MossyTrunk utilise votre compte mossyleaf…", the reason and the button "Se connecter avec mossyleaf" to retry.
- `sign-out`: "Se déconnecter" in the sidebar account block ends the session and goes through the mock's end-session.
- `account-block`: workspace name, e-mail, "Se déconnecter", language select "Langue" (workspace and e-mail hidden below 53.75rem). The "Gérer mon compte mossyleaf" link is in Paramètres, not here.
- `language`: dropdown "Langue" ("Language" in English) at the bottom of the menu, options "Français" and "English"; the page reloads in that language and the choice is saved with the account.
- `menu`: group Ventes (Commandes, Marchés & salons, Remises, Canaux de vente), Atelier (Créations, Planning, Produits, Fournisseurs), Bureau (Bilan produits, Comptabilité), Paramètres, and the entry Carnet de bord on top; the current entry is highlighted.
- `brand`: "mossytrunk" logo at the top left links to `/`.
- `titles`: each page title is in the browser tab and as the page heading; back links ("← Commandes") above sub-pages.
- `toasts`: confirmations appear bottom right (`data-test` toast) and disappear by themselves; an action the API refuses shows its reason in an error toast and the page keeps its state.
- `loading-bar`: green bar at the top during navigation and API calls.
- `phone-menu`: on a narrow screen the menu becomes a strip that scrolls sideways.
- `workspaces`: `demo` sees "Atelier Mousse", `autre` "Autre atelier", `volume` "Atelier Volume"; data never crosses between them.
- `unknown-page`: an address that does not exist shows the framework's 404.

## How to get to it (user POV)

- Any address on `http://localhost:21010`; signed out, the browser goes to `http://localhost:21012/mossyleaf/authorize?...&redirect_uri=http%3A%2F%2Flocalhost%3A21010%2Flogin%2Fcheck`.
- Menu entries in the left column; the account block sits at the bottom.
- `/login` directly: redirects to the mock unless a failure is being shown.

## Driving it with verify

- Every `verify run` signs in as `demo` first (`VERIFY_ACCOUNT=autre|volume|<new name>` to change). `steps/switch-account.mjs` signs out, checks the mock page, signs in as `autre` and waits for "Autre atelier".
- `verify doctor` asserts the redirect follows the ports (authorize on 21012 with `redirect_uri` on 21010).
- Tour: every menu entry is clicked from the sidebar and its heading asserted; the language dropdown is switched to English (menu reads "Orders") and back; an unknown address returns 404; the last step clicks "Se déconnecter" and asserts the redirect to the mock.
- Handles: `getByRole('combobox', { name: 'Langue' })` then `getByRole('option', { name: 'English' })`, `getByRole('button', { name: 'Se déconnecter' })`, `getByRole('link', { name: 'Commandes', exact: true })`.

## Gotchas

- Sign-out goes mock `endsession` then `/login`; the browser ends on the mock form again.
- The dev stack shows the Symfony debug toolbar; the harness blocks it.
- Not driven: a failed sign-in page (needs the mock to reject), the real accounts site, the phone menu strip, the loading bar.
- "Se déconnecter" goes through the mock's end-session to its sign-in page, whose `load` event can hang in the container: click with `{ noWaitAfter: true }` and wait for the URL with `waitUntil: 'commit'`, then for `input[name="username"]` (as `steps/switch-account.mjs`).
