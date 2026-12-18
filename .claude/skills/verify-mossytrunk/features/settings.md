# Settings

The workspace's own configuration: connected selling services, order, supplier order and product reference formats, planning defaults, colours.

## Sub-features

- `account`: the workspace name as the muted line under the title and the button-link "Gérer mon compte mossyleaf" in the header (only when the accounts URL is set; it is on this stack).
- `sections`: the list on the left ("Services connectés", "Références", "Planning", "Apparence", then the link "Nouveautés"), anchors that move to the section and focus it; on phones only the section list is hidden (the sections follow each other) and "Nouveautés" stays, after the last section.
- `services`: card "Services connectés": "Ajouter un service" (in the card header once a service exists; in the empty line "Aucun service…" before) lists SumUp, Etsy, the website shop ("Autre service"), and "Déjà ajouté" on those in use; each connected service shows a status (Accès incomplets, Prêt, Connecté, À connecter), its options as one muted line ("Ventes en ligne · article inconnu : me demander", with "N article à associer" as a link) and one visible button: "Compléter les accès" (incomplete), "Connecter" (configured, not authorized) or "Importer les ventes" (ready), then the menu "Plus".
- `service-form`: dialog "Ajouter {service}" / "Modifier {service}": fields per service (SumUp: Code marchand, Clé API; Etsy: Keystring, Shared secret, "Adresse de retour" with "Copier l'adresse de retour"; website: Adresse du site, Jeton), "Où rattacher les ventes" (Au marché du jour / En ligne), "Quand un article est inconnu" (Créer le produit / Me demander).
- `service-actions`: the visible button ("Compléter les accès", "Connecter" for the Etsy sign-in, "Importer les ventes") and the menu "Plus : {service}": "Articles", "Importer le catalogue", "Écrire les références sur {service}", "Publier le catalogue", "Modifier", "Déconnecter", then "Supprimer" in red after a separator; the confirmations open from the menu and focus returns to "Plus" when cancelled; the progress of an import or a publication shows on the row.
- `items-linker`: "Articles" (described by the service): "Articles à associer" and "Articles déjà associés (N)" with "Associer" per row (button "Enregistrer l'association"), "Relancer l'import {service}".
- `connect-callback`: after the outside sign-in the browser returns to the settings with a banner ("… connecté", "La connexion à … a été annulée", "n'a pas pu confirmer la connexion").
- `references`: card "Références": one table (Élément, Format, Exemple) of orders, supplier orders and products, each row with "Modifier le format des {kind}": Format, Balises (Date, Année, Mois, Jour, Heure et minute, Numéro croissant, Code aléatoire, Code du type, Début du nom), "Revenir au format d'origine", scope "Prochaines créations seulement" / "Renuméroter aussi l'existant".
- `planning-settings`: card "Planning": the sentence on the left, "Marge" (days) and "Enregistrer" on the right, then "Jour de repos", "Étapes de sortie" ("Ajouter une étape", rename, days, per design, waiting, move, remove).
- `discard-guard`: in a service form, a typed key then Esc or "Fermer" opens "Abandonner la saisie ?" ("Continuer la saisie" / "Abandonner la saisie"; a click outside does nothing); "Annuler" leaves without asking.
- `appearance`: card "Apparence": themes Mousse, Terre cuite, Fjord, Prune, Nuit and custom "Fond" and "Accent" colours; saved with the account.
- `changelog`: page "Nouveautés" (`/settings/changelog`): the GitHub releases of the repository, newest first, each a collapsible "vYYYY.MM.DD.HHMM" with its date; the newest is open, with its sections "Features", "Bug Fixes", "Performance Improvements" open and the others (Chores, Documentation…) closed; each item shows its scope, its subject and a "#N" link to the pull request; GitHub unreachable: "Les nouveautés ne sont pas disponibles pour le moment."; notes stay in English.

## How to get to it (user POV)

- Menu "Paramètres" (`/settings`); the link "Nouveautés" under the section list opens the changelog (no sidebar entry); the order list's "Associer les articles" link goes to the items linker; "Connecter" leaves for the service's own sign-in and returns to `/settings/{service}/callback`.
- The service actions appear by service state and kind: exactly one visible button per state, the catalogue actions of the menu only on website, SumUp and Etsy-like services that support them.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- The workspace "Atelier Mousse" has the two fixture services "Etsy" and "Site web" (fake keys) and no SumUp. Never type a real key: nothing below saves a service.

- **Open the page.** `await page.goto('/settings')`. Heading "Paramètres" with "Atelier Mousse" under it, the link "Gérer mon compte mossyleaf", the section list, cards "Services connectés", "Références", "Planning", "Apparence".
- **Service form, guarded then cancelled.** "Ajouter un service", pick SumUp, type a key, press Esc. `await page.getByRole('button', { name: 'Ajouter un service' }).click()`, `await page.getByRole('dialog', { name: 'Ajouter un service' }).getByRole('button', { name: /^SumUp/ }).click()`, `await sumup.getByLabel('Clé API').fill('sup_verify_typed_never_saved')`, `await page.keyboard.press('Escape')`. The picker closes at once, the dialog "Ajouter un service" (described by "SumUp") opens, Esc shows "Abandonner la saisie ?". "Continuer la saisie" keeps the typed key; `await sumup.getByRole('button', { name: 'Annuler', exact: true }).click()` leaves without asking.
- **Edit form opened and cancelled.** `await page.getByRole('button', { name: 'Plus : Etsy', exact: true }).click(); await page.getByRole('menuitem', { name: 'Modifier', exact: true }).click()`. Dialog "Modifier le service" (described by "Etsy") with "Adresse de retour" and "Copier l'adresse de retour"; "Annuler" closes it.
- **Items linker.** `await page.getByRole('button', { name: 'Plus : Etsy', exact: true }).click(); await page.getByRole('menuitem', { name: 'Articles', exact: true }).click()`. Dialog "Articles" (described by the service) with "Articles à associer"; Esc closes it. Nothing is linked.
- **Edit a reference format.** In "Références" open "Modifier le format des commandes", type `VRF-{date}-{random}`, keep "Prochaines créations seulement", "Enregistrer le format". `await references.getByRole('button', { name: 'Modifier le format des commandes', exact: true }).click()`, `await dialog.getByLabel('Format').fill('VRF-{date}-{random}')`, `await dialog.getByRole('radio', { name: /Prochaines créations seulement/ }).click()`, `await dialog.getByRole('button', { name: 'Enregistrer le format', exact: true }).click()`. The "Exemple" line follows the typing, toast "Format des commandes enregistré.", the card lists `VRF-{date}-{random}`.
- **Restore the format.** Reopen the dialog, click "Revenir au format d'origine", save. `await dialog.getByRole('button', { name: /^Revenir au format d'origine/ }).click()`. Toast again, the card lists `CMD-{date}-{random}`.
- **Planning margin.** In the card "Planning" raise "Marge" (the field named "Jours de marge avant l'événement") by 2 days and save. `await margin.fill('5'); await margin.press('Tab'); await planning.getByRole('button', { name: 'Enregistrer', exact: true }).click()`. Toast "Réglages du planning enregistrés."; after a reload the field still reads 5. The journey then puts the original value back the same way.
- **Appearance.** Click the theme "Fjord", reload, then "Mousse". `await page.getByRole('radio', { name: 'Fjord' }).click()`. Toast "Apparence enregistrée.", the page turns blue-grey (`<html style>` carries `--theme-accent: #2f6a8f`), the radio stays checked after a reload; "Mousse" brings the default back.
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/settings.mjs` saves shots `settings`, `service-discard-guard`, `service-form-etsy`, `items-linker`, `reference-format-edited`, `reference-format-saved`, `reference-format-restored`, `planning-margin-<n>-before-save`, `planning-margin-<n>-saved`, `theme-fjord`, `theme-mousse-restored` and prints `proof:` lines (the intermediate values are read back after a reload inside the journey). Then, for the restored state:
  - `verify sql "select kind, template from reference_format where workspace_id = (select id from workspace where name = 'Atelier Mousse') order by kind"` returns `order|CMD-{date}-{random}` (the row exists once a format was saved).
  - `verify sql "select count(*) from \"order\" where reference like 'VRF-%'"` returns `0`: "Prochaines créations seulement" renumbered nothing.
  - `verify sql "select ready_days_before, rest_day from planning_settings where workspace_id = (select id from workspace where name = 'Atelier Mousse')"` returns `3|1`.
  - `verify sql "select theme_background, theme_accent from app_user where email = 'demo@mossytrunk.local'"` returns `#f5f5f3|#5b7f3a` (Mousse; Fjord is `#eef2f5|#2f6a8f`).
  - `verify sql "select service from service_connection where workspace_id = (select id from workspace where name = 'Atelier Mousse') order by service"` returns `etsy` then `website`: the cancelled forms added nothing.
  - End with `verify reset`.

## Gotchas

- The fixture workspace has two connected services, "Etsy" and "Site web" (fake keys), with "1 article à associer" on one of them; there is no SumUp service, but the product list still offers "Exporter pour SumUp".
- The rest-day dropdown ("lundi") traps the page's accessibility tree while open: close it before reaching other controls (the journey never opens it).
- The user's theme is empty until a first choice; after the run it holds Mousse's two colours, not null.
- The `reference_format` row of orders may not exist before the first save; the proof query then returns a row it did not return before.
- Not driven, missing precondition: adding or editing a service with a key, "Importer les ventes", "Importer le catalogue", "Publier le catalogue", "Écrire les références sur {service}", "Connecter" and its callback banners, "Associer" in the linker (all call, or store a key for, a real service; only the e2e suite's fake gateways are safe: `make e2e`); "Renuméroter aussi l'existant" (rewrites every order reference, definitive); the custom "Fond" and "Accent" colour pickers (hex entry, covered by the e2e `theme.spec.js`); the rest day, step list and per-design/waiting options of the planning card (only the margin is saved).
