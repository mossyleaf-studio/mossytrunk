# Accounting

URSSAF turnover declarations by month or quarter, the yearly Artiste-auteur declaration of commissions, and a CSV export of orders for the accountant.

## Sub-features

- `year`: select "Année".
- `periodicity`: toggle group (aria-label "Déclarer à l'URSSAF") in the page header next to "Année": "Chaque mois" and "Chaque trimestre" (toasts "Vous déclarez désormais chaque …").
- `pending`: under "Déclarations URSSAF", line "Encore N période à déclarer :" listing the pending periods other than the selected one as buttons that select them (hidden when none); below the ledger, the year total "{année} : CA, cotisations".
- `ledger`: grid "Périodes de l'année", each cell with the amount and a status: Déclarée, Montant modifié, En retard, À déclarer, En cours, À venir, Avant l'activité.
- `slip`: the selected period's declaration: dates, "Ventes de marchandises (BIC)", Commandes, "Cotisations estimées", "À déclarer avant le", "Répartition par moyen de paiement".
- `declare`: "Marquer comme déclarée (N commandes)" (toast "Déclaration {période} marquée comme déclarée."); "Annuler la déclaration" with confirmation; "Montant modifié" when orders changed after declaring.
- `artist-author`: section "Artiste-auteur" at the bottom of the page, shown once the workspace has a commission: select "Année artiste-auteur", slip "Déclaration artiste-auteur {année}" with the status (En cours, À déclarer, Déclarée, Montant modifié), "Recettes encaissées", the line on the 34 % allowance, "Commissions payées" and "Cotisations estimées ({taux})", the commissions paid in the year (links to their pages), the link "Ouvrir l'Urssaf artistes-auteurs"; "Marquer l'année comme déclarée" (finished years only, toast "Déclaration artiste-auteur {année} marquée comme déclarée.") and "Annuler la déclaration" with confirmation.
- `stock-potential`: card "Stock à vendre": "Articles en stock", "Chiffre d'affaires potentiel", "URSSAF estimée", "Coût du stock restant", "Revenu potentiel".
- `export`: card "Exporter les commandes": "Mois dernier", "Trimestre dernier", "Cette année", "Période personnalisée" (two dates), summary "Toutes les commandes du … au …", "Télécharger le CSV".

## How to get to it (user POV)

- Menu "Comptabilité" (`/accounting`); opens on the first pending period, else the current one; the ledger cells select a period. The Artiste-auteur section opens on its oldest year to declare or changed, else the current one.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Workspace "Atelier Mousse" declares monthly and has orders in at least two past months (the fixtures sell from about 80 days ago), so at least two periods are "En retard" or "À déclarer" and none is declared.

- **Open the page.** Menu "Comptabilité". `await page.goto('/accounting')`. Heading "Comptabilité", "Déclarations URSSAF", the first pending period as the declaration slip, "Stock à vendre", "Exporter les commandes".
- **Switch to quarters.** `await page.getByRole('button', { name: 'Chaque trimestre' }).click()`. Toast "Vous déclarez désormais chaque trimestre."; the ledger shows four cells. After a reload the button stays pressed. Then `await page.getByRole('button', { name: 'Chaque mois' }).click()`, toast "Vous déclarez désormais chaque mois." Wait for each toast before the next click.
- **Declare a period.** On the first pending period, `await slip.getByRole('button', { name: /^Marquer comme déclarée/ }).click()`. Toast "Déclaration {période} marquée comme déclarée." ({période} reads « du 1er trimestre 2026 », « de mai 2026 » or « d'avril 2026 ») and the slip moves to the next pending period.
- **Declare a second one.** The same button on that next period; its ledger cell now reads "Déclarée".
- **Withdraw the first one.** Pick the year of the period in "Année" (in January the first pending period is of the year before), then its ledger cell `await page.getByRole('button', { name: /^{période} :/ }).click()` (slip says "Déclarée le …"), then "Annuler la déclaration" and the same label in the confirm box. Toast "Déclaration {période} annulée." ({période} as above) The period is "À déclarer" or "En retard" again; the second stays declared.
- **Export the orders.** With "Mois dernier" selected, `await page.getByRole('link', { name: 'Télécharger le CSV' }).click()` downloads `commandes-<from>-au-<to>.csv`; then "Cette année", "Trimestre dernier", then "Période personnalisée" with the last 30 days typed into the two date fields.
- **Declare a year of commissions.** The fixtures only pay commissions this year, so the steps file first adds one paid on 31 December of last year (API, `fetch` from the page), then reloads. The slip "Déclaration artiste-auteur {last year}" reads "À déclarer" and lists it; "Marquer l'année comme déclarée" shows the toast and "Déclarée le …"; its "Annuler la déclaration" (confirm) puts it back; declare it again. The year select reaches the current year ("En cours", the fixtures' paid portrait, no declare button).
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/accounting.mjs` saves shots `accounting-page`, `accounting-quarterly`, `accounting-monthly`, `accounting-declare-before`, `accounting-declared-first`, `accounting-declared-second`, `accounting-withdraw-before`, `accounting-withdrawn`, `accounting-export-year`, `accounting-export-custom`, `accounting-artist-due`, `accounting-artist-declared`, `accounting-artist-current` (and `artist` at four widths) and prints `proof:` lines (periods, CSV name and order count). Then:
  - `verify sql "select declaration_periodicity from workspace where name = 'Atelier Mousse'"` returns `monthly`.
  - `verify sql "select year, income_cents from artist_author_declaration"` returns one row: last year and `45000`; `urssaf_declaration` holds no row for it.
  - `verify sql "select period, turnover_cents from urssaf_declaration order by period"` returns exactly one row: the second declared period (`YYYY-MM`) with the turnover shown on its slip; the withdrawn one has no row.
  - `verify sql "select count(*) from \"order\" where workspace_id = (select id from workspace where name = 'Atelier Mousse') and status = 'open' and placed_at >= date_trunc('year', now())"` equals the printed `orders=` of the "Cette année" CSV (the export leaves cancelled and refunded orders out); for the custom range, the same count with `placed_at >= current_date - 30 and placed_at < current_date + 1` equals its `orders=`.

## Gotchas

- The periodicity change is saved at once (toast, one `PUT` per click). A second click made while the first save is still running is dropped, yet the buttons show the second choice: wait for the toast before clicking again, and check `verify sql` afterwards. The steps file ends on monthly.
- "Marquer comme déclarée" only shows for a finished period ("À déclarer", "En retard", "Montant modifié"); the current month and the future ones have none.
- Declaring stores the turnover shown at that moment: it must be read before a later order change makes the period "Montant modifié".
- The CSV is a download, not a page: its order count comes from the file the steps file reads, so a mismatch with the SQL count (an order placed near midnight) is read against `docs/business/` before it is called a bug.
- Not driven: the year select (the fixtures hold one year of orders; a second year needs orders dated last year), the "Montant modifié" status (needs an order changed after declaring) and declaring a quarter (the recipe stays on months; a quarter would be stored with key `YYYY-T1`).
