# Product report (Bilan produits)

Which products earn, which to restock, reprice or drop, read over a period, in six views of the same data. A side sheet explains each product's verdict.

## Sub-features

- `period`: select "Période": "12 derniers mois", "Depuis le début", "Année {n}"; empty "Aucune vente sur cette période."
- `overview`: block "Vue d'ensemble" above the views: "Marge" (with "Taux de marge"), "Encaissé" (with the orders), "Panier moyen" (with the items per order), "Remises" (share of the full price, share of items discounted), "Stock qui dort" (only when the period reaches today); arrows and signed changes against the previous period (none "Depuis le début"); link "Résultat net au tableau de bord"; warning on unknown costs with "Produits sans coût"; table by category (Catégorie, Vendus, Encaissé, Part de l'encaissé, Marge, Part de la marge, Taux de marge, row "Total"); "Comment c'est calculé".
- `views`: switch "Vue": Palmarès, Décisions, Concentration, Matrice, Stock, Événements (choice kept in the address).
- `palmares`: full-width ranked table, one row per product (rank, "Produit", "Vendus", "Remisés", bar, figure under the ranking's header; the bar is left out when the table is narrow: sheet open, small screen; on a phone the name takes a full line, with "Vendus", "Remisés" and the figure under it), 20 rows a page, toolbar with "Rechercher un produit", the segmented "Classer par" (Encaissé, Articles vendus, Remises, Marge) and the legend at the right, no placeholder box before a product is picked, hover tooltip (Plein tarif, Remises, Encaissé, Marge, En stock); click a row to open the sheet.
- `decisions`: toolbar with the search and "{n} produits" on the right; a search that hides every product shows "Aucun produit ne correspond aux filtres." with "Effacer les filtres"; blank cells (no dash); verdict pills carry an icon; verdict tiles "Tous", "À réassortir", "À arrêter", "Prix à revoir", "À surveiller", "À garder", "Trop tôt"; table Produit, Verdict, Classe, Quadrant, Vendus, Rythme, Marge, Marge par unité, Stock, Tient, Par événement (every header sorts); search; text "Comment c'est calculé".
- `concentration`: curve "Marge cumulée" with the sentence "N produits sur M apportent X % de la marge", bars Marge and Produits.
- `matrix`: scatter per category: pace against margin per unit with the limit lines, quadrants Vedette, Cheval de trait, Énigme, Poids mort; "Hors matrice": table Produit, Catégorie, Vendus, Verdict.
- `stock`: table Produit, Vendus, En stock, bars ("Vendus sur la période", "Encore en stock"; left out below 64rem), "Le stock tient", 20 rows a page, "Classer par" (Stock le plus court, Stock le plus long, Unités en stock), "tient N commandes".
- `events`: heat table products by events with the legend "Teinte : unités vendues pour 100 commandes", "—" when the product was not on sale, 20 rows a page.
- Scrolled sideways, the tables of `decisions` and `events` keep the "Produit" column and its header in place.
- `sheet`: side sheet "Pourquoi ce verdict" (Temps en vente, Rythme, Marge par unité, Part de la marge, Stock), "D'où vient la marge", "Où il s'est vendu" (table Événement, bar, Vendus), "Page du produit", "Fermer le détail".

## How to get to it (user POV)

- Menu "Bilan produits" (`/reports/products`); a product name in Palmarès, Décisions or Matrice opens the sheet; the sheet's "Page du produit" goes to the product.
- For a past year, Décisions, Matrice and the product sheet stay without verdicts or stock and say "Cette période est terminée : choisissez une période qui va jusqu'à aujourd'hui…", Stock says "Le stock se lit à aujourd'hui : choisissez une période qui va jusqu'à aujourd'hui…".

## Driving it with verify

Read-only page: nothing is saved, so the proof is the figures on screen against `verify sql` on the same orders.

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo` (about three hundred orders over past events, so the verdicts differ).
- The period starts on "12 derniers mois" (the page's default).

- **Open the page.** Menu "Bilan produits". `await page.goto('/reports/products')`. Heading "Bilan produits", the block "Vue d'ensemble" (figures and category table) and the view tabs.
- **Change the period.** `await choose(page.getByRole('combobox', { name: 'Période' }), 'Depuis le début')`, after "Année {current}". The overview and every view follow; "12 derniers mois" brings it back.
- **Palmarès.** In the toolbar, "Classer par" "Articles vendus" (the last header becomes "Articles vendus" and the legend "Au plein tarif" / "Remisés" shows) then "Marge"; "Rechercher un produit" `Brume` leaves "Voir le détail de Sticker Brume"; click the first bar, `await page.getByRole('button', { name: /^Voir le détail de / }).first().click()`. The sheet shows the product's name, "D'où vient la marge", "Où il s'est vendu" and the link "Page du produit"; "Fermer le détail" closes it.
- **Décisions.** Tab "Décisions": tiles from "Tous", the line "Comment c'est calculé", search `Brume`, then the product's button opens the sheet with "Pourquoi ce verdict" and "Temps en vente".
- **Concentration, Matrice, Stock, Événements.** One click each on its tab. Concentration shows "Marge cumulée" and "N produits sur M apportent X % de la marge"; Matrice a quadrant name; Stock "Vendus sur la période", "Encore en stock" and the sort "Stock le plus long"; Événements "Teinte : unités vendues pour 100 commandes". After a reload the last tab stays selected (the choice lives in the address).
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/product-report.mjs` saves shots `report-default-period`, `report-overview` (at 390, 1024, 1280 and 1440), `report-period-year`, `report-period-all`, `report-palmares-search`, `report-sheet-from-palmares`, `report-decisions-sheet`, `report-concentration`, `report-matrix`, `report-stock`, `report-events`, `report-back-to-default` and prints the key figures of each period with the category table's total. Then `verify sql "select sum(l.quantity), sum(l.unit_price_cents * l.quantity - l.discount_cents) from order_line l join \"order\" o on o.id = l.order_id where o.status = 'open' and l.product_id is not null and o.workspace_id = (select id from workspace where name = 'Atelier Mousse')"` returns units and cents equal to the printed `depuis le début` total of the categories (units as is, cents as euros). Screenshot `report-sheet-from-palmares` names the product whose "Page du produit" link the log prints.

## Gotchas

- Verdicts need enough orders: the fixture may show many "Trop tôt".
- The six views are one toggle group (`.product-reports__view`), not ARIA tabs: the steps file clicks them by their text.
- Fixture dates follow today, so `demo` and `volume` usually have sales in the current year only ("Période" offers "12 derniers mois", "Année {current}", "Depuis le début"). Not driven for that reason: the past-period notices ("Cette période est terminée : choisissez une période qui va jusqu'à aujourd'hui…" in Décisions, Matrice and the sheet, "Le stock se lit à aujourd'hui…" in Stock). They need an earlier year of orders (early January, or an order dated last year added through "Nouvelle commande"); then choose "Année {last year}".
- Also not driven: the matrix hover and the other sort orders of Stock, the pages of the tables (above 20 products), tooltip contents, the empty "Aucune vente sur cette période." (a workspace without orders: `VERIFY_ACCOUNT=autre` has only a few products).
