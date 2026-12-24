# MossyTrunk feature map

Read this index, grep a word to find its file, then read that file. Each file has Sub-features, How to get to it, Driving it with verify, Gotchas. Proof of a change = screenshot of the action, screenshot of the result and one `verify sql` row.

## Baseline

- Stack up (`verify up`), `verify doctor` ok, fixtures just loaded (`verify reset`).
- Signed in as `demo` (`demo@mossytrunk.local`, workspace "Atelier Mousse"): the run does it. Other fixture accounts: `autre` ("Autre atelier"), `volume` ("Atelier Volume").
- Stable fixture names: stickers "Sticker Aurore", "Sticker Brume", "Sticker Bruyère" (references `STI-AURORE`, `STI-BRUME`, `STI-BRUYERE`), events "Marché des créateurs" (12 days ago, Lyon) and "Salon fantastique" (in 20 days, Lille), suppliers "Imprimerie du Lac" and "Atelier Textile". A Latin-looking name ("Accusamus") is random filler.
- Every form modal asks "Abandonner la saisie ?" ("Continuer la saisie" / "Abandonner la saisie", danger) when Esc or "Fermer" would drop what was typed, and a click on the backdrop does nothing then (it closes a clean dialog); Esc first closes what is open on top (list, calendar, menu, popover, tooltip, nested dialog, inline name field), one per press, and focus goes back to what opened it; over a dialog, an error toast is one of those layers and goes first; Esc in the variants field first adds what was typed; a variant typed and not yet added (variants field, category form included) counts as typed input; a message above a dialog can be clicked or tapped (close, undo, link) and never closes it; "Annuler" inside a form leaves without asking, and a saved form closes without asking. While any form holds unsaved input, a reload, leaving the app or a link click (Turbo visit) asks for confirmation too; a navigation the app starts after a save asks nothing.
- Labels are French; switch the language dropdown to English to see the English words.
- Report an unreachable path with the command and the missing precondition. Do not call a skipped entry point verified.

## Driving conventions

- Start every recipe from the baseline unless its `Preconditions:` say otherwise; a recipe that saves something ends with `verify reset` before the next one.
- Prefer ARIA roles and the French accessible names (`getByRole`, `getByLabel`); `data-test` only where a role is impractical (`toast`, `order-total`, `order-form-total`).
- Every command in a recipe is literal: the Playwright call goes into a steps file as written, and `verify sql '…'` runs as written.
- Each feature has its journey `steps/<feature>.mjs` that runs its recipe in order: `verify run .claude/skills/verify-mossytrunk/steps/<feature>.mjs`.
- Read data that moves with today (dates, references with a random suffix) from the page or the database, never hard-code it.

## Proof and skip reporting

- Capture the action and its result, not only the last screen: a `shot()` before and after each save.
- A save is proven by a second, read-only view of the stored value: the row from `verify sql`, or the page reloaded.
- Name the feature file and the entry point used with each proof.
- Report an unreachable path with the command tried and the missing precondition. Never report a skipped entry point as verified through another one.

## Feature entry contract

Each feature file starts with an H1 and one paragraph on what the user sees. Then exactly four H2s, in this order:

1. `Sub-features`: short IDs, one line each.
2. `How to get to it (user POV)`: every entry point.
3. `Driving it with verify`: starts with `Preconditions:`, then labeled bullets `**Action.** what the user does. `command`. What they then see.`, ending with a `**Proof.**` bullet (screenshots and the `verify sql` row).
4. `Gotchas`: traps that waste or invalidate a run, and each path left undriven with its missing precondition.

## Features

- [sign-in.md](sign-in.md): sign in, sign out, mock account form, login error page, left menu, account block, language, toasts, write timeout and expired-session errors, loading bar, phone menu, workspaces, 404. Journey: `steps/sign-in.mjs`.
- [dashboard.md](dashboard.md): Carnet de bord, year, planning card, warnings (no cost, stock), receipt, by month chart, by event, best sellers, monthly table, year comparison, welcome. Journey: `steps/dashboard.mjs`.
- [orders.md](orders.md): order list, filters, search, unassigned items, new order modal, draft, import sales, selection actions, order detail, identify product, split, discounts on an order, supplies, margin, postage, comment, merge, refund, delete. Journey: `steps/orders.mjs`.
- [events.md](events.md): markets and fairs list, new event, event detail, edit, preparation, report, sales target, expenses, donations, missing-order banner, order check, stock check. Journey: `steps/events.mjs`.
- [discounts.md](discounts.md): discount rules list, new rule, conditions, actions, period, manual rules, start or stop, edit, delete. Journey: `steps/discounts.mjs`.
- [channels.md](channels.md): sales channels list, add channel, channel detail, costs per order, supplies, prices, batch prices, main channel. Journey: `steps/channels.mjs`.
- [commissions.md](commissions.md): customers of custom work, new customer, private person or business, SIRET, edit, delete. Journey: `steps/commissions.mjs`.
- [designs.md](designs.md): Créations, workbench, collections, new design, variants, renditions, release plan, release collection, design detail. Journey: `steps/designs.mjs`.
- [planning.md](planning.md): Planning page, overview timeline, to-do list, restock preparation, release steps, event preparation. Journey: `steps/planning.mjs`.
- [products-stock.md](products-stock.md): product list, filters, stock value, new product, supplies, categories and variants, restock, stock history, edit, archive, delete, move variant, batch edit, export, product detail, movements, price history, channel prices, design link. Journey: `steps/products-stock.mjs`.
- [supplier-orders.md](supplier-orders.md): supplier orders list, suppliers, new supplier order, draft, detail, unpack parcel, edit, merge, delete. Journey: `steps/supplier-orders.mjs`.
- [product-report.md](product-report.md): Bilan produits, period, Palmarès, Décisions, Concentration, Matrice, Stock, Événements, product sheet. Journey: `steps/product-report.mjs`.
- [accounting.md](accounting.md): Comptabilité, URSSAF periodicity, declaration ledger, declare, orders CSV export. Journey: `steps/accounting.mjs`.
- [settings.md](settings.md): Paramètres, connected services (SumUp, Etsy, website), service form, items linker, connect callback, reference formats, planning defaults, appearance themes. Journey: `steps/settings.mjs`.
- [console-commands.md](console-commands.md): encryption key generator, cover rule discounts, SumUp transaction and Etsy receipt debug. Not driven.

## Tour

`.claude/skills/verify-mossytrunk/verify run .claude/skills/verify-mossytrunk/steps/tour.mjs` walks every page of the menu, opens the dialogs and menus reachable from them, asserts a handle on each and saves a screenshot. It confirms nothing that deletes or sends; it only changes the appearance theme and the URSSAF periodicity, and puts both back. Run `verify reset` first if earlier journeys mutated data, and expect one console error: the 404 of the deliberate unknown-page step. It takes about 3 minutes.

## Not driven

Each feature file lists what its journey leaves out, with the reason, under "Not driven". Across the map:

- Connected services (SumUp, Etsy, the website): adding one with a key, its imports, catalogue reads, exports and publications. `verify` never configures a real service, and the fixture connections point at no reachable gateway.
- The real accounts site (the stack signs in on the mock), the empty-workspace welcome, hover tooltips.
- Console commands: `features/console-commands.md` drives them with `docker compose exec`, not through `verify run`.
- Paths whose precondition no fixture account has, such as a year with sales in the previous year (past-year notices, the dashboard's year comparison).
