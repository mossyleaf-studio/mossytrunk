# Products and stock

The catalogue (articles and supplies), product types with variants, per-product stock lots in FIFO order, prices per channel and the history of prices.

## Sub-features

- `list`: `/products`: switch "Articles" / "Fournitures", table Nom, Type, Collection, Variantes, Réserve, Coût, Vente, Marge, "Ventes {année}"; "Tout sélectionner"; paging 20/50/100; stock badges "Négatif", "Stock bas", "Stock vide", "Unique".
- `filters`: search "Rechercher un produit", multi-selects "Type" and "Variante" (checkboxes with a count per option, "Tous les types · n sur N", "Effacer"; picked values show as removable tags "Type : …" with "Tout effacer"; the URL holds `type=` once per picked type), "{n} archivés", and at the right of the tags row the toggles "{n} produits en stock bas", "{n} produits sans coût d'achat"; a filter that hides every row shows "Aucun produit ne correspond aux filtres." with "Effacer les filtres"; filters live in the address (`?search=`, `?stock=low`, `?purchase-price=missing`).
- `stock-value`: line "Stock à vendre" for the shown products (Articles en stock, Chiffre d'affaires potentiel, URSSAF estimée, Coût du stock restant, Revenu potentiel).
- `new-product`: "Nouveau produit" (Nature Article/Fourniture, Type, Nom, Prix de vente, Variantes, "Référence et stock": Référence, Prix d'achat, "Alerte stock bas", prix par canal), "Ajouter le produit"; label preview "Aperçu de l'étiquette".
- `new-supply`: "Nouvelle fourniture" for kind Fourniture (no price, never sold).
- `types`: "Types de produit": list, "Ajouter un type" (Nom, Couleur from 12 colours + custom, Variantes with up, down, rename, remove, archive, "Code et affichage": Code, "Préfixer le nom des produits"), edit, archive, delete; "Types archivés".
- `type-on-the-fly`: "＋ Créer un type…" in the product form.
- `restock`: row menu "Actions : {nom}" then "Réapprovisionner": Variante, Quantité reçue, Total payé, Coût unitaire, "Ajouter au stock"; toast "{n} unités ajoutées au stock de « … »."
- `history`: row action "Historique de la réserve de {nom}": lots from oldest to newest with Date, Origine (Achat, Commande fournisseur, Inventaire, Retour de commande), Reçus, Restants, Coût unitaire; bar "Vendu en premier" to "Reçu en dernier".
- `edit`: row action "Modifier {nom}" (same form).
- `archive`: row menu items "Archiver" / "Désarchiver": a product leaves the sale lists; "Type archivé" tag.
- `delete`: row menu item "Supprimer" (last, red) with confirmation "Supprimer {nom}"; past orders keep their lines.
- `move-variant`: row menu item "Déplacer une variante" (dialog "Déplacer une variante": Variante, Destination Nouveau produit / Produit existant, Nom du produit, Dans la variante, "Déplacer"); "Faire de {nom} une variante" (dialog "Faire une variante de ce produit").
- `selection`: ticking rows: "{n} produits sélectionnés", the bar replaces the toolbar with "Modifier les produits" (dialog "Modifier la sélection": type, variants to add or remove, low-stock alert, channel price "Prix à partir du"), "Supprimer les produits" and the ✕ "Désélectionner".
- `export`: "Exporter pour {service}" downloads the catalogue CSV (only for connected services that support it).
- `detail`: `/products/{id}`: "Modifier", "Réapprovisionner"; facts Référence, Type, Variantes, Prix de vente, Coût unitaire du stock ("Jamais acheté"), Marge, En réserve, Vendus ("N en {année} (M au total)"), potential turnover.
- `detail-stock`: card "Réserve" (lots) and "Mouvements" (Date, Mouvement: Vente, "Inventaire (surplus)", "Inventaire (manquant)", Utilisée pour une commande, Variante, Quantité, Coût).
- `prices`: card "Prix {nom du canal} (canal principal)" (the price history): current price "depuis le …", pencil "Modifier le prix du {date}" opens an inline form (Prix, "Depuis le", "Enregistrer", "Annuler"; current price: "Corriger le prix actuel ne crée pas de nouvelle ligne."); "Ajouter un prix passé" opens the same fields with "Ajouter le prix"; "Supprimer le prix du {date}" with confirmation (toast "Prix supprimé de l'historique."), only when the history holds more than one price (no fixture product does: add a past price first, e.g. on "Sticker Mousse"); each other channel's price is in the facts row with a pencil "Modifier le prix {canal}".
- `discard-guard`: a typed name or variant in the type form, then Esc or "Fermer", opens "Abandonner la saisie ?"; the type list closes at once.
- `design`: card "Design": button "Créer son design" opens an inline form ("Gabarit de ce produit", "Créer le design", "Annuler"); "Rattacher à un design" for an existing one; link to the design once attached; creating it opens the design's page.

## How to get to it (user POV)

- Menu "Produits"; a row's name opens the detail; row action icons carry their label as accessible name; the dashboard warnings link to filtered lists; Paramètres › services "Éléments" can create or link products.
- "Exporter pour…" (in « Plus ») needs a connected service with catalogue export; "Faire de {nom} une variante" only for a product without variants.
- "Créer son design" appears on a product without design and needs at least one template (Créations › Gabarits).

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixture products used: "Sticker Brume" (`STI-BRUME`, single), "Print Forêt" (`PRI-FORET`, variants A5, A4, A3), type "Print" (offers A5, A4, A3) with the gabarit "Tirage 15×15". The recipe creates "Print Lierre" (`VERIFY-LIERRE`), "Verify Ortie" (`VERIFY-ORTIE`, type "Verify") and "Print Forêt A3".
- Run `verify run .claude/skills/verify-mossytrunk/steps/products-stock.mjs` for the whole journey; the bullets below are its steps in order. It mutates data: `verify reset` afterwards.

- **Filter.** Open the list, then `/products?stock=low`. `await page.goto('/products?stock=low')`. Only the low-stock products are listed (the script prints the row count).
- **Create a product with variants.** Choose "Nouveau produit". `await page.getByRole('button', { name: 'Nouveau produit' }).click()`. The dialog "Nouveau produit" opens. Choose type Print, fill "Nom" `Lierre`, the main price (`getByLabel(/^Prix .+ \(canal principal\)$/)`) `15`, click the chip `A4` (A5 is already on), open "Référence et stock", set "Référence" `VERIFY-LIERRE` and "Alerte stock bas" `3`, then `getByRole('button', { name: 'Ajouter le produit' })`. Toast "Produit « Print Lierre » ajouté." and the dialog closes.
- **Create a type on the fly.** In a second "Nouveau produit" dialog choose the option "＋ Créer un type…", fill "Nom du nouveau type" `Verify`, click `getByRole('button', { name: 'Créer', exact: true })`, then name `Ortie`, price `4`, reference `VERIFY-ORTIE`, "Ajouter le produit". Toast "Produit « Verify Ortie » ajouté."
- **Edit.** Search `Lierre` (`/products?search=Lierre`), `getByRole('button', { name: 'Modifier Print Lierre' })`, set the main price `18`, `getByRole('button', { name: 'Enregistrer' })`. Toast "Produit « Print Lierre » mis à jour."
- **Restock.** Search `Brume`, the row menu `getByRole('button', { name: 'Actions : Sticker Brume' })` then `getByRole('menuitem', { name: 'Réapprovisionner' })`; spinbuttons "Quantité reçue" `5` and "Total payé" `15`; "Ajouter au stock". Toast "5 unités ajoutées au stock de « Sticker Brume »." Then `getByRole('button', { name: 'Historique de la réserve de Sticker Brume' })` opens "Réserve" (described by "Sticker Brume") with a new lot of 5; close with "Fermer".
- **Batch edit.** Search `VERIFY-`, tick `getByRole('checkbox', { name: 'Sélectionner Print Lierre' })` and `Sélectionner Verify Ortie`; "2 produits sélectionnés". Open "Modifier les produits" and close it untouched with "Fermer" (it closes at once, see Gotchas). Reopen it, set the main price `6` and "Alerte stock bas" `4`, click "Appliquer à 2 produits". Toast "2 produits mis à jour.", the selection clears.
- **Past price, then delete it.** Open the "Print Lierre" detail (`getByRole('link', { name: 'Print Lierre' })`). In the region `getByRole('region', { name: /^Prix .+ \(canal principal\)$/ })` click "Ajouter un prix passé", `getByLabel('Prix', { exact: true })` `2`, `fillDate(getByRole('group', { name: 'Depuis le' }), <today minus 120 days>)`, "Ajouter le prix". Toast "Historique des prix mis à jour." and a fourth, oldest price. Then `getByRole('button', { name: /^Supprimer le prix du / }).last()` and, in the alert dialog, "Supprimer le prix". Toast "Prix supprimé de l'historique."
- **Design link.** On the same detail, region "Design": "Créer son design", the gabarit "Tirage 15×15 (Print)" is preselected, "Créer le design". Toast "Design enregistré." and the app opens the new design's page (`/designs/<id>`, its declination card with "Voir le produit"); "Voir le produit" brings back the product, whose card now shows the link with "Ouvrir le design pour le décliner sur un autre gabarit".
- **Archive and restore.** Search `Ortie`, the row menu `Actions : Verify Ortie` then the item "Archiver". Toast "Produit « Verify Ortie » archivé : il n'est plus proposé à la saisie."; after `page.reload()` the active list has no Ortie row (the script prints 0). Click the chip `getByRole('button', { name: /archivé/ })`, then the row menu item "Désarchiver". Toast "Produit « Verify Ortie » désarchivé."
- **Delete.** Search `Ortie`, `getByRole('button', { name: 'Supprimer Verify Ortie' })`, alert dialog "Supprimer le produit". Toast "Produit « Verify Ortie » supprimé."
- **Move a variant.** Search `Forêt`, the row menu `Actions : Print Forêt` then the item "Déplacer une variante"; in "Déplacer une variante" choose variant `A3` (`getByRole('group', { name: 'Variante', exact: true })`), "Nom du produit" `Forêt A3`, "Déplacer". Toast "Déplacé vers « Forêt A3 — A3 »." (with a target variant; "Déplacé vers « {produit} »." without)
- **Proof.** Screenshots saved by the script, in order: `list`, `filter-low-stock`, `create-lierre-filled`, `create-lierre-saved`, `create-ortie-filled`, `create-ortie-saved`, `edit-lierre-filled`, `edit-lierre-saved`, `restock-filled`, `restock-saved`, `stock-history`, `batch-opened`, `batch-filled`, `batch-saved`, `price-past-filled`, `price-past-saved`, `price-past-deleted`, `design-form`, `design-created`, `design-linked`, `archived`, `restored`, `deleted`, `move-variant-filled`, `move-variant-saved`. Then, each returning the expected rows:
  - `verify sql "select p.name, p.selling_price_cents, s.low_stock_threshold, p.variants::text, p.archived_at is null from product p join product_stock_setting s on s.product_id = p.id where p.reference = 'VERIFY-LIERRE'"` returns `Lierre|600|4|["A5","A4"]|t` (create, edit, batch).
  - `verify sql "select ps.price_cents from product_selling_price ps join product p on p.id = ps.product_id where p.reference = 'VERIFY-LIERRE' order by ps.since"` returns `1500`, `1800`, `600` (the past price of 200 was added then deleted).
  - `verify sql "select i.on_hand, l.quantity, l.total_cost_cents, l.origin from stock_lot l join stock_item i on i.id = l.item_id join product p on p.id = i.product_id where p.reference = 'STI-BRUME' order by l.received_at desc limit 1"` returns `<on hand>|5|1500|purchase`.
  - `verify sql "select count(*) from product where reference = 'VERIFY-ORTIE'"` returns `0`, and `verify sql "select name from product_type where name = 'Verify'"` returns `Verify` (delete; the type stays).
  - `verify sql "select p.name, p.variants::text from product p where p.name in ('Forêt', 'Forêt A3') order by p.name"` returns `Forêt|["A5","A4"]` and `Forêt A3|["A3"]` (move variant, with the target variant `A3`); `verify sql "select p.name, i.variant, i.on_hand from stock_item i join product p on p.id = i.product_id where p.name in ('Forêt', 'Forêt A3') order by 1, 2"` lists no `Forêt|A3` row and one `Forêt A3` row with the moved stock.
  - `verify sql "select d.name, g.name from design_declination dc join design d on d.id = dc.design_id join gabarit g on g.id = dc.gabarit_id join product p on p.id = dc.product_id where p.reference = 'VERIFY-LIERRE'"` returns one row ending in `Tirage 15×15` (design link).
  - Archive and restore are proved by the toasts, the post-reload row count and the `archived` / `restored` screenshots (the stored state ends at `archived_at` null before the delete).

## Gotchas

- Database name of a product is "Brume"; "Sticker" is its type, shown in every label. The recipe's SQL therefore uses references (`VERIFY-LIERRE`) or bare names (`Forêt A3`).
- Single products (no variants, like "Sticker Brume") offer "Faire une variante"; only products with variants ("Print Forêt") offer "Déplacer une variante".
- The fixture has 2 products in low stock and 2 without a buying cost: the list counters show them.
- The batch dialog "Modifier la sélection" closes at once with Esc, a click outside or "Fermer" while nothing was typed; typing a field first asks "Abandonner la saisie ?". Check this path again after a change to `BaseModal`, `useFormDirty` or `ProductBatchForm`.
- The "Types de produit" dialog closes with its "Fermer" button, not Escape.
- A product created with a type that has no variants (the "Verify" type) is single; a Print product always keeps at least one variant chip on.
- Not driven, missing precondition: "Exporter pour {service}" needs a connected service that exports its catalogue (SumUp CSV), and no fixture workspace has one (Paramètres only adds real services, never configure one here); "Faire de {nom} une variante" needs a single product whose type offers variants, and no fixture product is both (`e2e/tests/move-variant.spec.js` covers it); the save of a supply ("Nouvelle fourniture") and type edits, archive, delete or variant renames in "Types de produit" are opened by the tour but not saved.
