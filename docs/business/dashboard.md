# Dashboard (Carnet de bord)

Results **per month and per year**, all events together. Home page of the app (`/` → `/dashboard`).

Model: `src/Reporting/Domain/SalesFigures.php` (the formula, shared with the [event report](event-report.md)),
`MonthlyResults.php` (bucketing), `PeriodResult.php` (sales and commissions together); use case `GetDashboard` → `GET /api/dashboard[?year=YYYY]`; UI `DashboardPage.vue`.

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| B1 | Same formula as an event: turnover = Σ order totals (Etsy orders included, with their shipping); URSSAF = the year's rate on sales (A12 of [accounting.md](accounting.md)) × turnover; result = turnover − cost of goods − expenses − URSSAF + donations (counted in the month the event starts, like its expenses, B3) | `SalesFigures::of()` | `MonthlyResultsTest`, `EventResultsTest` |
| B2 | An order counts in the **month of its date** (Europe/Paris) | `MonthlyResults::of()` | `MonthlyResultsTest` (UTC/Paris boundary) |
| B3 | An event's expenses (its shares of shared expenses, [events.md](events.md) E8) count in the **month the event starts** (even when it spans two months) | `MonthlyResults::of()` | `MonthlyResultsTest` |
| B4 | A year is the **sum of its months** (URSSAF rounded per month, then summed) | `MonthlyResults::year()`, `SalesFigures::add()` | `MonthlyResultsTest` |
| B5 | Selectable years = years with orders, expenses or paid commissions, plus the current year | `GetDashboardHandler` | `GetDashboardTest` |
| B6 | The year's events = events **starting** in the year (as for expenses, B3), ranked by result, best first | `DateRange::startsIn()`, `GetDashboardHandler` | `GetDashboardTest` |
| B7 | Best sellers = order lines of the year's orders (B2) summed per product, all variants together, after their share of the discounts (O20); top 5 products, and every category (uncategorized products together, « Sans catégorie »), by sales | `ProductSalesLedger::within()`, `SalesByProduct`, `GetDashboardHandler` | `SalesByProductTest`, `GetDashboardTest` |
| B8 | Supplies and channel costs (charges + postage) of the orders count like their cost of goods: in the month of the order (B2); supplies consumed at an event's inventory count in the month the event starts (B3); all shown together as « Frais de vente » in the tables | `SalesFigures`, `ResultsTable.vue` | `ChannelCostTest` |
| B9 | A **paid commission** counts for its total in the month of its payment day (as in the Artiste-auteur declaration, [accounting.md](accounting.md) A9); an unpaid one counts nowhere. It is in the results per month and per year only, never in the order count, the events or the best sellers | `PaidCommissions`, `PeriodResult` | `MonthlyResultsTest`, `GetDashboardTest` |
| B10 | The Artiste-auteur contributions of the commissions are **estimated** at the workspace's rate on commissions for the year ([accounting.md](accounting.md) A12, 12.17 % until changed) of what was cashed and taken off the result, like URSSAF for the sales (rounded per month, B4). The 12.17 %: they are due on 66 % of it (the 34 % allowance) plus 15 %, so 75.9 %: pension 6.15 % (6.90 % less the State's 0.75 point), CSG 9.20 % and CRDS 0.50 % on 98.25 %, training 0.35 % (the uncapped pension, 0.40 %, is paid by the State), 16.03 % in all. Rates of 2026, the same in 2027 ([Sécurité sociale des artistes auteurs](https://www.secu-artistes-auteurs.fr/artiste-auteur/mon-activite-artistique/cotisations-et-contributions-sociales/taux-de-cotisations)). Not counted: the pension ceiling (48 060 € in 2026), the IRCEC supplementary pension, income tax | `ContributionRates` | `MonthlyResultsTest` |

## Display

- An « À traiter » card at the top (hidden when it has no row), one row per thing to handle, each with a link: first, one row for the work more than 3 days late ([planning.md](planning.md) R36), then up to 3 due planning items (late first, then this week; a step links to `/planning`, a restock to its supplier order) and « n autres étapes à traiter » for the rest, then the products never bought (their cost counts as 0 €, so the result is overstated), then the products negative or low in stock. Articles and supplies are counted apart, one row per kind that has something to show (« 3 articles sans coût d'achat », « 1 fourniture sans coût d'achat »), each linking to the products list of that kind (`/products?purchase-price=missing`, `&kind=supply` for supplies; `/products?stock=low`, same suffix), so the list shows exactly the rows counted. Nothing is ticked from the dashboard: ticking happens on the planning and the event page.
- Year selector; the year's result as a receipt in two groups, each with its subtotal: « Ventes de produits » (ventes − coût d'achat − dépenses − URSSAF) and « Commissions » (commissions − cotisations artiste-auteur), then the result (one untitled group when no commission was paid), with the result as a share of the turnover (sales and commissions) the number of orders and events, and the number of paid commissions (when there is one).
- Bar chart of the monthly result, always the twelve months of the year, from a zero baseline (green gain, red loss, value on each bar, hover/focus for figures).
- The year's events as bars of their result (B6), and the best sellers (B7).
- Table month by month with the year total (accessible view of the chart); « CA » is the sales and the commissions, « URSSAF » the contributions on both, in the table as in the chart; months without orders, expenses nor paid commissions are hidden until « Afficher les 12 mois ». A table comparing years appears once there are at least two.
