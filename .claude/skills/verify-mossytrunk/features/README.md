# MossyTrunk feature map

Read this index, grep a word to find its file, then read that file. Each file has Sub-features, How to get to it, Driving it with verify, Gotchas. Proof of a change = screenshot of the action, screenshot of the result and one `verify sql` row.

## Baseline

- Stack up (`verify up`), `verify doctor` ok, fixtures just loaded (`verify reset`).
- Signed in as `demo` (`demo@mossytrunk.local`, workspace "Atelier Mousse"): the run does it. Other fixture accounts: `autre` ("Autre atelier"), `volume` ("Atelier Volume").
- Stable fixture names: stickers "Sticker Aurore", "Sticker Brume", "Sticker Bruyère" (references `STI-AURORE`, `STI-BRUME`, `STI-BRUYERE`), events "Marché des créateurs" (12 days ago, Lyon) and "Salon fantastique" (in 20 days, Lille), suppliers "Imprimerie du Lac" and "Atelier Textile". A Latin-looking name ("Accusamus") is random filler.
- Every form dialog and drawer asks "Abandonner la saisie ?" ("Continuer la saisie" / "Abandonner") when Esc, a click outside or "Fermer" would drop what was typed; "Annuler" inside a form leaves without asking, and a saved form closes without asking.
- Labels are French; switch the language dropdown to English to see the English words.
- Report an unreachable path with the command and the missing precondition. Do not call a skipped entry point verified.

## Features

- [sign-in.md](sign-in.md): sign in, sign out, mock account form, login error page, left menu, account block, language, toasts, loading bar, phone menu, workspaces, 404. Steps: `steps/switch-account.mjs`.
- [dashboard.md](dashboard.md): Carnet de bord, year, planning card, warnings (no cost, stock), receipt, by month chart, by event, best sellers, monthly table, year comparison, welcome.
- [orders.md](orders.md): order list, filters, search, unassigned items, new order drawer, draft, import sales, selection actions, order detail, identify product, split, discounts on an order, supplies, margin, postage, comment, merge, refund, delete. Steps: `steps/place-order.mjs`.
- [events.md](events.md): markets and fairs list, new event, event detail, edit, preparation, report, sales target, expenses, donations, missing-order banner, order check, stock check. Steps: `steps/create-event.mjs`.
- [discounts.md](discounts.md): discount rules list, new rule, conditions, actions, period, manual rules, start or stop, edit, delete.
- [channels.md](channels.md): sales channels list, add channel, channel detail, costs per order, supplies, prices, batch prices, main channel.
- [designs.md](designs.md): Créations, workbench, collections, templates (gabarits), new design, declinations, release plan, release collection, design detail.
- [planning.md](planning.md): Planning page, overview timeline, to-do list, restock preparation, release steps, event preparation.
- [products-stock.md](products-stock.md): product list, filters, stock value, new product, supplies, product types and variants, restock, stock history, edit, archive, delete, move variant, batch edit, export, product detail, movements, price history, channel prices, design link. Steps: `steps/restock-product.mjs`.
- [supplier-orders.md](supplier-orders.md): supplier orders list, suppliers, new supplier order, draft, detail, unpack parcel, edit, merge, delete. Steps: `steps/unpack-supplier-order.mjs`.
- [product-report.md](product-report.md): Bilan produits, period, Palmarès, Décisions, Concentration, Matrice, Stock, Événements, product sheet.
- [accounting.md](accounting.md): Comptabilité, URSSAF periodicity, declaration ledger, declare, orders CSV export.
- [settings.md](settings.md): Paramètres, connected services (SumUp, Etsy, website), service form, items linker, connect callback, reference formats, planning defaults, appearance themes.
- [console-commands.md](console-commands.md): encryption key generator, cover rule discounts, SumUp transaction and Etsy receipt debug. Not driven.

## Tour

`.claude/skills/verify-mossytrunk/verify run .claude/skills/verify-mossytrunk/steps/tour.mjs` walks every page of the menu, opens the dialogs and menus reachable from them, asserts a handle on each and saves a screenshot. It confirms nothing that deletes or sends; it only changes the appearance theme and the URSSAF periodicity, and puts both back. Run `verify reset` first if earlier journeys mutated data, and expect one console error: the 404 of the deliberate unknown-page step. It takes about 3 minutes.

## Not driven

Every save that ends a dialog except those in `steps/`; refund, delete, merge, split, identify; connected services and their imports; the real accounts site; the empty-workspace welcome; hover tooltips; console commands.
