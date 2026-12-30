# Sign in, sign out and the frame

Every page shares one frame (left menu, account block, language). Sign-in goes through mossyleaf accounts; locally that is a mock OIDC server.

## Sub-features

- `sign-in`: opening any page signed out goes to the mock, then back to the page; `/` lands on the Carnet de bord.
- `mock-form`: the mock's form (field `username`, optional `claims` box, button "Sign-in"): `demo`, `autre`, `volume` are fixture accounts, any other name creates a new account only when the `claims` box carries an `email` (without it the sign-in fails and `/login?failed=1` shows the error page); claim `name` names the workspace it opens, claim `mossytrunk_workspace` joins the workspace an invitation opened with that name, or opens it; a name already held by a personal workspace is refused; claim `email_verified: true` is needed to link a user from before accounts by email).
- `login-error`: when sign-in fails, `/login?failed=1` shows heading "Connexion", the intro "MossyTrunk utilise votre compte mossyleaf…", the reason and the button "Se connecter avec mossyleaf" to retry.
- `sign-out`: the menu item "Se déconnecter" of the sidebar account button ends the session and goes through the mock's end-session.
- `account-block`: the button at the bottom of the sidebar (initials square, workspace name, e-mail; only the square below 53.75rem, named "Compte {espace}") opens a menu: workspace and e-mail, the group "Langue" with the radio items "Français" and "English", and "Se déconnecter". The "Gérer mon compte mossyleaf" link is in Paramètres, not here.
- `language`: radio items "Français" and "English" of the account menu ("Account" menu, group "Language", in English); the page reloads in that language and the choice is saved with the account; a save that fails shows an error toast (until closed, or until the language is chosen again) and the page and the checked item keep the language of before.
- `menu`: group Ventes (Commandes, Marchés & salons, Remises, Canaux de vente), Sur mesure (Commissions, Clients), Atelier (Créations, Planning, Produits, Fournisseurs), Bureau (Bilan produits, Comptabilité), Paramètres, and the entry Carnet de bord on top; the current entry is highlighted.
- `brand`: "mossytrunk" logo at the top left links to `/`.
- `titles`: each page title is in the browser tab and as the page heading; back links ("← Commandes") above sub-pages.
- `toasts`: confirmations appear bottom right (`data-test` toast, one row, an icon, at most 20rem wide) and disappear by themselves (an error stays until closed; archiving a product adds an « Annuler » button); an action the API refuses shows its reason in an error toast and the page keeps its state.
- `write-failed`: a write that times out shows an error toast "L'enregistrement est peut-être passé : vérifiez la liste avant de réessayer." (a read says the plain timeout); a write answered 401 (session expired, e.g. signed out in another tab) keeps the page and the form as typed, shows the error toast "Session expirée, reconnectez-vous." with the link "Se connecter" opening `/login` in a new tab (the form also keeps the message inline, and an open pop-in shows its own « Se connecter » link under its title, clear of the toasts and reachable with Tab); a read answered 401 still goes to sign-in; the order preview counts as a read (needs a failing API or an expired session).
- `loading-bar`: green bar at the top during navigation and API calls.
- `phone-menu`: on a narrow screen the menu becomes a strip that scrolls sideways.
- `workspaces`: `demo` sees "Atelier Mousse", `autre` "Autre atelier", `volume` "Atelier Volume"; data never crosses between them.
- `unknown-page`: an address that does not exist shows the framework's 404.
- `load-failed`: when the data of a page fails to load, a red notice "Impossible de charger les données." with the reason and a "Réessayer" button sits under the title; a detail page whose item does not exist (deleted product, wrong address) shows "Cet élément est introuvable." with the link back to its list above the title (not repeated in the notice); forms that load a list or the workspace settings (restock, release, event, the order drawer, the discount rule form) show the same notice with a retry, and so does the connected services card when the products fail to load; a failed list never shows its empty state; the merge dialogs of an order and of a supplier order show the same notice with the merge button disabled until the candidates load.
- `saved-not-refreshed`: when a write succeeds but the reload of the list that follows fails, a green toast confirms the save and an amber toast "Enregistré, mais la liste n’a pas pu être actualisée." follows (needs a failing API).

## How to get to it (user POV)

- Ports below are those of a run with no ticket; for a ticket, use your own (SKILL.md, "Verify a ticket").
- Any address on `http://localhost:21010`; signed out, the browser goes to `http://localhost:21012/mossyleaf/authorize?...&redirect_uri=http%3A%2F%2Flocalhost%3A21010%2Flogin%2Fcheck`.
- Menu entries in the left column; the account block sits at the bottom.
- `/login` directly: redirects to the mock and drops any past failure; a failed sign-in shows on `/login?failed=1`, which survives a language change.
- The failed-sign-in page without a real failure: `/login/check?state=forged&code=forged` (signed out).

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- The run signs out, then signs in as `autre`, `demo` again and a new account: nothing else is needed, but the new account stays in the database (`verify reset` removes it).

- **Open the app.** Open `/`. `await page.goto('/')`. The URL becomes `/dashboard`, heading "Carnet de bord", the account block shows `demo@mossytrunk.local` and "Atelier Mousse".
- **Brand link.** Click "Paramètres" then the "mossytrunk" logo. `await page.getByRole('link', { name: 'mossytrunk', exact: true }).click()`. The URL is `/dashboard` again.
- **Switch language.** Open the account button and choose "English". `await page.getByRole('button', { name: /^Compte / }).click(); await page.getByRole('menuitemradio', { name: 'English' }).click()`. The menu reads "Orders", `<html lang="en">`.
- **Language is saved with the account.** Drop the `locale` cookie and reload. `await page.context().clearCookies({ name: 'locale' }); await page.reload()`. The menu still reads "Orders", so the account holds the choice.
- **Switch back.** `await page.getByRole('button', { name: /^Account / }).click(); await page.getByRole('menuitemradio', { name: 'Français' }).click()`. The menu reads "Commandes".
- **Phone menu.** Resize to 390 wide and reload. `await page.setViewportSize({ width: 390, height: 844 })`. The menu is a strip under the header whose `scrollWidth` exceeds its `clientWidth`.
- **Unknown page.** `await page.goto('/no-such-page')`. Status 404 (expect one console error in the browser log).
- **Sign out.** Open the account button, click "Se déconnecter". `await page.getByRole('button', { name: /^Compte / }).click(); await Promise.all([page.waitForURL(new RegExp(`localhost:${ports[2]}|/login`), { waitUntil: 'commit' }), page.getByRole('menuitem', { name: 'Se déconnecter' }).click({ noWaitAfter: true })])` then `await page.locator('input[name="username"]').waitFor()`. The mock's form shows; the `load` event can hang, hence `noWaitAfter` and `commit`.
- **Failed sign-in page.** `await page.goto('/login/check?state=forged&code=forged')`. Heading "Connexion", the intro "MossyTrunk utilise votre compte mossyleaf…", an alert with the reason and the link "Se connecter avec mossyleaf".
- **Retry, then sign in as `autre`.** Click the link, fill `username` with `autre`, click "Sign-in". `await page.getByRole('link', { name: 'Se connecter avec mossyleaf' }).click()`, `await page.locator('input[name="username"]').fill('autre')`, `await page.getByRole('button', { name: 'Sign-in' }).click()`. The URL is `/dashboard`, the account block shows "Autre atelier" and `autre@mossytrunk.local`; `/products` has no "Sticker Brume".
- **Signed-out page returns to itself.** Sign out, open `/products`, sign in as `demo`. `await page.goto('/products')` then the mock form. The mock's `authorize` address shows, then the URL ends on `/products` with "Sticker Brume" listed.
- **New account opens its own workspace.** Sign out, open `/login`, fill `username` with `fern-<suffix>` and the `claims` box with `{"email":"fern-<suffix>@verify.test","name":"Fern <suffix>"}`. `await page.locator('textarea[name="claims"]').fill(JSON.stringify({ email, name }))`. The URL is `/dashboard`, the account block shows the email and workspace "Fern <suffix>", the page shows "Pas encore de ventes" and the link "Créer un événement" (`/events?new`), no "Année" select.
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/sign-in.mjs` saves shots `signed-in-demo`, `language-before`, `language-english`, `language-back-to-french`, `phone-menu`, `not-found`, `after-sign-out`, `login-error`, `signed-in-as-autre`, `autre-products-isolated`, `back-on-requested-page`, `new-account-welcome` and prints `proof:` lines (the new account's email carries the suffix). Then:
  - `verify sql "select language from app_user where email = 'demo@mossytrunk.local'"` returns `fr` (it was `en` before the last switch; the `locale` cookie test above proves the intermediate value).
  - `verify sql "select w.name, u.email from app_user u join workspace w on w.id = u.workspace_id where u.email like 'fern-%@verify.test' order by u.created_at desc limit 1"` returns `Fern <suffix>|fern-<suffix>@verify.test`.
  - `verify sql "select count(*) from product p join workspace w on w.id = p.workspace_id where w.name like 'Fern %'"` returns `0`.
  - `verify sql "select count(*) from app_user where email like 'fern-%@verify.test'"` counts the accounts created by past runs.
  - End with `verify reset`.

## Gotchas

- `verify doctor` asserts the redirect follows the ports (authorize on 21012 with `redirect_uri` on 21010): run it when the mock form never shows.
- Sign-out goes mock `endsession` then `/login`; the browser ends on the mock form again, whose `load` event can hang in the container.
- `VERIFY_ACCOUNT=<new name>` cannot create an account: `drive.mjs` types no `claims`, the sign-in fails for lack of an email. Use the new-account step above.
- The user's language starts empty (browser language, French here); after the run it is `fr`, not empty.
- The dev stack shows the Symfony debug toolbar; the harness blocks it.
- Not driven: the real accounts site, the invitation claim `mossytrunk_workspace` (needs a workspace opened by an invitation; the e2e suite covers it), a name already held by a personal workspace (`WorkspaceNameTaken`), the loading bar (hidden under 150ms on a local stack), toasts and the "Abandonner la saisie ?" guard (driven in settings.md and the feature files that save), the tooltips.
