# Accounting (Comptabilité)

What to declare to l'URSSAF, when, and the orders as a CSV file for the accountant.
A micro-entrepreneur selling goods declares, per month or per quarter, the **turnover cashed** in that period
(line « Ventes de marchandises (BIC) »), even when it is 0 €.

| Concept | Meaning |
|---|---|
| Periodicity | `monthly` (default) or `quarterly`, chosen per workspace (`Workspace::declarationPeriodicity`) |
| Period | A month (`2026-09`) or a quarter (`2026-T3`) in Europe/Paris time |
| Turnover of a period | Σ totals of the orders placed in it (after discounts: what customers paid) |
| Declaration | A period marked « déclarée », with the turnover declared and the moment (`UrssafDeclaration`) |

Model: `src/Accounting/Domain/`; overview `src/Accounting/Application/GetUrssafOverview/`.

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| A1 | A period is declared by the **last day of the following month**: monthly → end of next month; quarterly → 30 April, 31 July, 31 October, 31 January | `DeclarationPeriod::deadline()` | `DeclarationPeriodTest` |
| A2 | Turnover of a period = Σ order totals whose date (Paris) falls in it; the estimated contribution is URSSAF 12.8 % of it (same rate as the event report) | `PeriodTurnover`, `UrssafContribution` | `AccountingUseCasesTest` |
| A3 | Status: « À venir » (not started), « En cours » (today inside), « À déclarer » (over, deadline not passed), « En retard » (deadline passed), « Déclarée », « Montant modifié » (declared, but its orders changed since), « Avant l'activité » (ends before the first order) | `DeclarationStatus::of()` | `DeclarationStatusTest`, `AccountingUseCasesTest` |
| A4 | Only a finished period can be marked declared; marking it again replaces the snapshot; the mark can be withdrawn (it does not change anything on urssaf.fr) | `UrssafDeclaration::record()`, `declare()`, `DeclarePeriodHandler`, `WithdrawDeclarationHandler` | `DeclarationPeriodTest`, `AccountingUseCasesTest` |
| A5 | Pending periods (to declare, late, changed) are listed from the period of the first order up to the last finished one, oldest first | `DeclarationStatus::isPending()`, `GetUrssafOverviewHandler` | `DeclarationStatusTest`, `AccountingUseCasesTest` |
| A6 | The CSV export lists every order between two days (inclusive, Paris time), oldest first, one line per order: reference, date, time, source (Saisie or the service's name), event, payment, item count, detail, subtotal, discounts, shipping, total cashed, cost of goods, supplies, channel costs, margin (total − all three). UTF-8 with BOM, `;` separator, decimal comma (opens as is in a French Excel) | `ExportOrdersHandler` | `AccountingUseCasesTest`, `accounting.spec.js` |
| A7 | Supplies and channel costs (fees, postage) never lower the declared turnover: URSSAF is on what was cashed | `PeriodTurnover` | `AccountingUseCasesTest` |
| A8 | A period's turnover is **split by payment method**: Carte, Espèces, Mixte (merged orders paid both ways, O14) and « Paiement non précisé » (manual orders, which carry no payment method); the split is shown only when the period used **more than one** method (with one, it repeats the amount) | `SalesLedger::turnoverByMonthAndPayment()`, `PeriodTurnover` | `SalesLedgerTest`, `AccountingUseCasesTest` |

## Use cases & API

| Use case | Endpoint |
|---|---|
| `GetUrssafOverview` | `GET /api/accounting/urssaf?year=` → periods of the year (each with `payments: {card\|cash\|mixed\|none: cents}`), pending periods, year totals |
| `ChoosePeriodicity` | `PUT /api/accounting/urssaf/periodicity` `{periodicity: monthly\|quarterly}` |
| `DeclarePeriod` | `PUT` / `DELETE /api/accounting/urssaf/{2026-09\|2026-T3}/declaration` |
| `ExportOrders` | `GET /api/accounting/orders.csv?from=YYYY-MM-DD&to=YYYY-MM-DD` (attachment `commandes-…-au-….csv`) |

## UI

`/accounting` (sidebar group « Bureau »): periodicity switch (« Chaque mois » / « Chaque trimestre ») and year in the header.

« Déclarations URSSAF » has a subtitle: the number of periods to declare (« 3 périodes à déclarer », with a link to each one that is not in the strip when it belongs to another year: « dont Octobre 2025 »), then the year's turnover and estimated contributions. The section is **one card**: the period strip on top (it selects the declaration), the selected period's declaration below.

- Strip: one cell per month or quarter with its short label, whole-euro amount and status pill (click or keyboard to select, `aria-pressed` on the selected one). Consecutive « Avant l'activité » periods fold into one muted cell that cannot be clicked (« Janv. → août · Avant l'activité »), consecutive « À venir » periods the same way; a single one keeps its own muted cell; when the selected period sits inside a folded cell, that cell is marked selected (`aria-current`). Lateness is said by the pill of each period, with no separate sentence.
- Declaration: the period and « À déclarer avant le 31 oct. 2026 · il y a 48 jours » on the left (the line in danger colour only when the period is late), the amount and « Ventes de marchandises (BIC) » on the right; then the split by payment method (only with two methods or more), the order count, the estimated contributions and the action « Marquer septembre comme déclaré » (or « Marquer le 3e trimestre comme déclaré ») / « Annuler la déclaration ».

Below, side by side on wide screens: « Stock à vendre » and « Exporter les commandes » (Mois dernier, Trimestre dernier, Cette année, Période personnalisée → « Télécharger le CSV »).
