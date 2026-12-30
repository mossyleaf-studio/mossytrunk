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

Income from commissions is declared apart, under the « Artiste-auteur » scheme (micro-BNC), once a year:
the **gross** commissions cashed in the calendar year, with no expense deducted. The 34 % allowance is applied
afterwards by Urssaf and the tax office, so MossyTrunk never deducts it. The « déclaration contrôlée » scheme
(declaring the profit) is not handled.

| Concept | Meaning |
|---|---|
| Artiste-auteur year | A calendar year, whatever the workspace's periodicity |
| Recettes encaissées | Σ totals of the commissions **paid** in the year, by payment day (Europe/Paris) |
| Artiste-auteur declaration | A year marked « déclarée », with the amount declared and the moment (`ArtistAuthorDeclaration`, its own table: a year never mixes with the periods above) |

Model: `src/Accounting/Domain/`; overviews `src/Accounting/Application/GetUrssafOverview/` and `GetArtistAuthorOverview/`.
Accounting reads commissions through its own port, `CommissionReceipts`.

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| A1 | A period is declared by the **last day of the following month**: monthly → end of next month; quarterly → 30 April, 31 July, 31 October, 31 January | `DeclarationPeriod::deadline()` | `DeclarationPeriodTest` |
| A2 | Turnover of a period = Σ order totals whose date (Paris) falls in it; the estimated contribution is the rate on sales of the period's own year (A12), as in the event report | `PeriodTurnover`, `ContributionRates` | `AccountingUseCasesTest` |
| A3 | Status: « À venir » (not started), « En cours » (today inside), « À déclarer » (over, deadline not passed), « En retard » (deadline passed), « Déclarée », « Montant modifié » (declared, but its orders changed since), « Avant l'activité » (ends before the first order) | `DeclarationStatus::of()` | `DeclarationStatusTest`, `AccountingUseCasesTest` |
| A4 | Only a finished period can be marked declared; marking it again replaces the snapshot; the mark can be withdrawn (it does not change anything on urssaf.fr) | `UrssafDeclaration::record()`, `declare()`, `DeclarePeriodHandler`, `WithdrawDeclarationHandler` | `DeclarationPeriodTest`, `AccountingUseCasesTest` |
| A5 | Pending periods (to declare, late, changed) are listed from the period of the first order up to the last finished one, oldest first | `DeclarationStatus::isPending()`, `GetUrssafOverviewHandler` | `DeclarationStatusTest`, `AccountingUseCasesTest` |
| A6 | The CSV export lists every order between two days (inclusive, Paris time), oldest first, one line per order: reference, date, time, source (Saisie or the service's name), event, payment, item count, detail, subtotal, discounts, shipping, total cashed, cost of goods, supplies, channel costs, margin (total − all three). UTF-8 with BOM, `;` separator, decimal comma (opens as is in a French Excel) | `ExportOrdersHandler` | `AccountingUseCasesTest`, `accounting.spec.ts` |
| A7 | Supplies and channel costs (fees, postage) never lower the declared turnover: URSSAF is on what was cashed | `PeriodTurnover` | `AccountingUseCasesTest` |
| A8 | A period's turnover is **split by payment method**: Carte, Espèces, Mixte (merged orders paid both ways, O14) and « Paiement non précisé » (manual orders, which carry no payment method); only the methods used are shown | `SalesLedger::turnoverByMonthAndPayment()`, `PeriodTurnover` | `SalesLedgerTest`, `AccountingUseCasesTest` |
| A9 | The Artiste-auteur amount of a year = Σ totals of the commissions whose payment day falls in it; an unpaid one counts nowhere. It is never added to the sales figures of this page (turnover, contributions, payment methods) nor to the stock or the orders CSV; the dashboard adds it to its results ([dashboard.md](dashboard.md) B9) | `YearReceipts`, `CommissionReceipts` | `ArtistAuthorUseCasesTest`, `PaidCommissionChangesNothingTest` |
| A10 | The section appears once the workspace has a commission (or a declared year). It lists every year from the first commission (its date or payment day) to the current one; a year with no paid commission is still declared, at 0 € | `GetArtistAuthorOverviewHandler` | `ArtistAuthorUseCasesTest` |
| A11 | Status: « En cours » (the current year), « À déclarer » (a finished year), « Déclarée », « Montant modifié » (declared, but its amount changed since). There is no deadline (it changes every year, the declaration opens in the spring of the following year), so no « En retard ». The contribution is estimated on the year's amount at its rate on commissions (A12); the dashboard rounds per month, so it may differ by a few cents ([dashboard.md](dashboard.md) B10) | `DeclarationStatus::ofYear()` | `ArtistAuthorDeclarationTest`, `ArtistAuthorUseCasesTest` |
| A12 | The **contribution rates** belong to the workspace, one pair per calendar year (on sales, on commissions), changed in Paramètres. A year without its own value takes the closest earlier year's, else 12.8 % and 12.17 %; changing a year leaves the others as they are. Every estimate uses the rate of its own year: a month (dashboard), the first day of an event (report, target), a declaration period; the stock potential uses the current year's. The list runs from the first sale or paid commission (2000 at the earliest) to the current year | `YearlyContributionRates`, `ContributionRates` | `YearlyContributionRatesTest`, `ContributionRatesApiTest` |
| A14 | Only a finished year can be marked declared; marking it again replaces the amount; the mark can be withdrawn | `ArtistAuthorDeclaration`, `DeclareArtistAuthorYearHandler`, `WithdrawArtistAuthorDeclarationHandler` | `ArtistAuthorDeclarationTest`, `ArtistAuthorUseCasesTest` |
| A13 | In the orders export, a text cell (reference, external references, source, event, payment, detail) starting with `=`, `+`, `-`, `@`, a tab or a carriage return is written with one apostrophe before it, so a spreadsheet keeps it as text instead of running it as a formula. Amounts stay numbers. The SumUp catalogue is not concerned: SumUp must get the exact names back ([sumup-import.md](sumup-import.md) S21) | `Csv::text()`, `ExportOrdersHandler` | `CsvTest`, `ExportOrdersCsvTest` |

## Use cases & API

| Use case | Endpoint |
|---|---|
| `GetUrssafOverview` | `GET /api/accounting/urssaf?year=` → periods of the year (each with `payments: {card\|cash\|mixed\|none: cents}`), pending periods, year totals |
| `ChoosePeriodicity` | `PUT /api/accounting/urssaf/periodicity` `{periodicity: monthly\|quarterly}` |
| `DeclarePeriod` | `PUT` / `DELETE /api/accounting/urssaf/{2026-09\|2026-T3}/declaration` |
| `GetArtistAuthorOverview` | `GET /api/accounting/artist-author` → `years` (newest first), each with `income`, `status`, `declaredIncome`, `declaredAt` and its paid `commissions`; empty without a commission |
| `DeclareArtistAuthorYear` / `WithdrawArtistAuthorDeclaration` | `PUT` / `DELETE /api/accounting/artist-author/{2025}/declaration` |
| `ExportOrders` | `GET /api/accounting/orders.csv?from=YYYY-MM-DD&to=YYYY-MM-DD` (attachment `commandes-…-au-….csv`) |

## UI

`/accounting` (sidebar group « Bureau »): periodicity switch (« Chaque mois » / « Chaque trimestre ») and year in the header; the selected period as a declaration slip (the URSSAF line and the amount to declare, its split by payment method, order count, estimated contributions, deadline, « Marquer comme déclarée » / « Annuler la déclaration »), the other pending periods as links, then the year ledger (one cell per month or quarter with amount and status, click to open it) and « Exporter les commandes » (Mois dernier, Trimestre dernier, Cette année, Période personnalisée → « Télécharger le CSV »). « Stock à vendre » and the export sit side by side on wide screens.

Below them, the « Artiste-auteur » section has its own year select (it opens on the oldest year to declare or changed, else the current one): the amount « Recettes encaissées », the line on the 34 % allowance, the number of paid commissions and the estimated contributions with their rate, the commissions paid in the year (each linked to its page), when the declaration opens with a link to Urssaf artistes-auteurs, « Marquer l'année comme déclarée » / « Annuler la déclaration ».
