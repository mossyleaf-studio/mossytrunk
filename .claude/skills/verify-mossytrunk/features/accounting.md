# Accounting

URSSAF turnover declarations by month or quarter, and a CSV export of orders for the accountant.

## Sub-features

- `year`: select "Année".
- `periodicity`: toggle group (aria-label "Déclarer à l'URSSAF") in the page header next to "Année": "Chaque mois" and "Chaque trimestre" (toasts "Vous déclarez désormais chaque …").
- `subtitle`: under "Déclarations URSSAF", "N périodes à déclarer" (or "Rien à déclarer"), "dont Octobre 2025" buttons that open a pending period of another year (hidden when none; the open one is `aria-pressed`), then "{année} : CA, cotisations".
- `ledger`: list "Périodes de l'année" on top of the card, each cell with a short label, the amount and a status pill: Déclarée, Montant modifié, En retard, À déclarer, En cours, À venir, Avant l'activité. Consecutive "Avant l'activité" (or "À venir") periods are one muted cell "Janv. → août · Avant l'activité" that is not a button (it gets `aria-current` when the selected period sits inside it).
- `slip`: below the strip in the same card, the selected period's declaration: period and "À déclarer avant le … · il y a N jours" (red when late) on the left, the amount and "Ventes de marchandises (BIC)" on the right, "Répartition par moyen de paiement" (only with two methods or more), Commandes, "Cotisations estimées".
- `declare`: "Marquer septembre comme déclaré" (or "Marquer le 3e trimestre comme déclaré"; toast "Déclaration {période} marquée comme déclarée."); "Annuler la déclaration" with confirmation; "Montant modifié" when orders changed after declaring.
- `stock-potential`: card (next to the export card on wide screens) "Stock à vendre": "Articles en stock", "Chiffre d'affaires potentiel", "URSSAF estimée", "Coût du stock restant", "Revenu potentiel".
- `export`: card "Exporter les commandes": "Mois dernier", "Trimestre dernier", "Cette année", "Période personnalisée" (two dates), summary "Toutes les commandes du … au …", "Télécharger le CSV".

## How to get to it (user POV)

- Menu "Comptabilité" (`/accounting`); opens on the first pending period, else the current one; the ledger cells select a period; at 390px the cells wrap, two per row, and the folded cell takes a full row; from 1200px a monthly year is 6 columns and a quarterly one 4, a folded cell spanning as many columns as the periods it holds.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Workspace "Atelier Mousse" declares monthly and has orders in at least two past months (the fixtures sell from about 80 days ago), so at least two periods are "En retard" or "À déclarer" and none is declared.

- **Open the page.** Menu "Comptabilité". `await page.goto('/accounting')`. Heading "Comptabilité", "Déclarations URSSAF" and its subtitle, the strip with the first pending period's declaration below it, "Stock à vendre", "Exporter les commandes".
- **Switch to quarters.** `await page.getByRole('button', { name: 'Chaque trimestre' }).click()`. Toast "Vous déclarez désormais chaque trimestre."; the strip shows at most four cells (a folded cell counts for the quarters it covers). After a reload the button stays pressed. Then `await page.getByRole('button', { name: 'Chaque mois' }).click()`, toast "Vous déclarez désormais chaque mois." Wait for each toast before the next click.
- **Declare a period.** On the first pending period, `await slip.getByRole('button', { name: /^Marquer .* comme déclaré/ }).click()`. Toast "Déclaration {période} marquée comme déclarée." ({période} reads « du 1er trimestre 2026 », « de mai 2026 » or « d'avril 2026 ») and the slip moves to the next pending period.
- **Declare a second one.** The same button on that next period; its ledger cell now reads "Déclarée".
- **Withdraw the first one.** Select its ledger cell `await page.getByRole('button', { name: /^{période} :/ }).click()` (slip says "Déclarée le …"), then "Annuler la déclaration" and the same label in the confirm box. Toast "Déclaration {période} annulée." ({période} as above) The period is "À déclarer" or "En retard" again; the second stays declared.
- **Export the orders.** With "Mois dernier" selected, `await page.getByRole('link', { name: 'Télécharger le CSV' }).click()` downloads `commandes-<from>-au-<to>.csv`; then "Cette année", "Trimestre dernier", then "Période personnalisée" with the last 30 days typed into the two date fields.
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/accounting.mjs` saves shots `accounting-page`, `accounting-quarterly`, `accounting-monthly`, `accounting-declare-before`, `accounting-declared-first`, `accounting-declared-second`, `accounting-withdraw-before`, `accounting-withdrawn`, `accounting-export-year`, `accounting-export-custom` and prints `proof:` lines (periods, CSV name and order count). Then:
  - `verify sql "select declaration_periodicity from workspace where name = 'Atelier Mousse'"` returns `monthly`.
  - `verify sql "select period, turnover_cents from urssaf_declaration order by period"` returns exactly one row: the second declared period (`YYYY-MM`) with the turnover shown on its slip; the withdrawn one has no row.
  - `verify sql "select count(*) from \"order\" where workspace_id = (select id from workspace where name = 'Atelier Mousse') and status = 'open' and placed_at >= date_trunc('year', now())"` equals the printed `orders=` of the "Cette année" CSV (the export leaves cancelled orders out); for the custom range, the same count with `placed_at >= current_date - 30 and placed_at < current_date + 1` equals its `orders=`.

## Gotchas

- The periodicity change is saved at once (toast, one `PUT` per click). A second click made while the first save is still running is dropped, yet the buttons show the second choice: wait for the toast before clicking again, and check `verify sql` afterwards. The steps file ends on monthly.
- "Marquer … comme déclaré" only shows for a finished period ("À déclarer", "En retard", "Montant modifié"); the current month and the future ones have none.
- Declaring stores the turnover shown at that moment: it must be read before a later order change makes the period "Montant modifié".
- The CSV is a download, not a page: its order count comes from the file the steps file reads, so a mismatch with the SQL count (an order placed near midnight, a refunded order) is read against `docs/business/` before it is called a bug.
- Not driven: the year select (the fixtures hold one year of orders; a second year needs orders dated last year), the "Montant modifié" status (needs an order changed after declaring) and declaring a quarter (the recipe stays on months; a quarter would be stored with key `YYYY-T1`).
