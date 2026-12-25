# Event report (Bilan d'un événement)

At the end of an event the user wants to know what was sold, what was spent and what is left.
The report is **computed on the fly** from the event and its orders — nothing is stored.

Model: `src/Reporting/Domain/SalesFigures.php` (formula shared with the [dashboard](dashboard.md)), `ProductSales.php`, `src/Shared/Domain/ContributionRates.php`;
use case `GetEventReport` → `GET /api/events/{id}/report`; UI: report card on `/events/{id}` (`EventReport.vue`).

## Formula

```
gross sales        = Σ order subtotals (unit selling price snapshot × qty)
discounts          = Σ order discounts (rules, « Remise {service} »)
turnover (CA)      = gross sales − discounts                  = Σ order totals
cost of goods      = Σ line costs (units taken from stock)
supplies           = Σ order supply costs (O17)
supplies consumed  = Σ cost of supplies missing at the event's inventories (K17)
channel costs      = Σ order channel charges + postage (O18)
URSSAF             = rate on sales × turnover   (rounded to the cent, half up)
donations          = Σ donations received at the event (events.md E9)
result (Résultat)  = turnover − cost of goods − supplies − supplies consumed − channel costs − expenses − URSSAF + donations
```

| # | Rule | Where | Tests |
|---|---|---|---|
| R1 | URSSAF contributions are the **rate on sales of the year the event starts in** ([accounting.md](accounting.md) A12, 12.8 % until changed) × the turnover (after discounts) | `ContributionRates` | `EventFiguresTest`, `MoneyTest` |
| R2 | Cost of goods uses the cost of the units **taken from stock at the time of sale** (oldest lot first, see [stock.md](stock.md)). A cost of 0 means *unknown* (product never bought) and is flagged with a warning icon | `ProductSalesLedger::ofEvent()`, `OrderRecap` | `EventReportTest`, `OrderRecapTest` |
| R3 | Only the event's own orders count | `GetEventReportHandler` | `EventReportTest` |
| R4 | The result can be negative (loss) | `SalesFigures::of()` | `EventFiguresTest` |
| R5 | Supplies and channel costs of the event's orders lower the result; they do not change the turnover nor URSSAF (rows shown only when not zero) | `SalesFigures::of()` | `ChannelCostTest` |
| R6 | Supplies found missing at the event's inventories (flyers, giveaways) are consumed by the event: « Fournitures consommées (inventaire) » lowers its result, in the list of events and the dashboard too (month the event starts, like its expenses) | `ConsumedSupplies`, `GetEventReportHandler`, `MonthlyResults::of()` | `StockCheckUseCasesTest` |
| R7 | Donations raise the result only: neither turnover nor URSSAF; shown as « + Dons reçus » after URSSAF when not zero, in the report and the dashboard | `SalesFigures::of()`, `presentation/composables/useResultLines.ts` | `EventFiguresTest`, `EventApiTest` |

## Display (visual grouping only — not domain concepts)

The report is a **receipt**: the result in large type (with its share of the turnover and the number of orders), next to the ledger
chiffre d'affaires − coût d'achat − dépenses − URSSAF (rate shown) = **Résultat**.

- **Chiffre d'affaires** unfolds (open when there are orders) into gross sales, discounts and the **orders recap**: an accordion
  grouped by **category → product → variants** (quantity and sales after their share of the discounts, O20, at each level — the products add up to the turnover without shipping; warning icon when a cost is unknown).
  Categories and names are the products' current ones (uncategorized or deleted products under « Sans catégorie »), see `GetEventReport/OrderRecap.php` (`OrderRecapTest`).
  The article list can be hidden with « Afficher le détail des articles » (remembered in the browser). Link to the orders list filtered on the event.
- Expenses are listed (and edited) in their own card below the receipt.
- An **upcoming** event without orders shows its **committed expenses** instead of a (negative) result.

## Sales target (Objectif de ventes)

An **upcoming** or **ongoing** event with expenses shows how much it must sell to break even (result = 0), over the event and per day.
Use case `GetSalesTarget` → `GET /api/events/{id}/target`; model `src/Reporting/Domain/SalesTarget.php`; UI: `SalesTarget.vue` in the upcoming report card, and in the result's summary once the event is ongoing or has orders (never for a past event).

```
cost rate          = median over past events with sales of (cost of goods + supplies + supplies consumed + channel costs) / turnover
target             = expenses / (1 − URSSAF rate − cost rate)       (rounded up to the cent)
target per day     = target / days of the event                      (rounded up to the cent)
usual sales per day = median over past events with sales of turnover / days
left to sell       = max(0, target − turnover already recorded on the event)
left per day       = left to sell / days left (today included)        (rounded up to the cent)
```

| # | Rule | Where | Tests |
|---|---|---|---|
| R8 | The target covers the event's expenses (its shares, E8), URSSAF (R1) and the **median** cost rate of the workspace's **past** events with a turnover > 0 (a median, so one odd event does not skew it). Without such an event the cost rate is 0. Donations are not counted | `SalesTarget::of()`, `GetSalesTargetHandler` | `SalesTargetTest`, `EventApiTest` |
| R9 | When URSSAF and the cost rate reach 100 % of the turnover the target is out of reach (`total`/`perDay` null) | `SalesTarget::of()` | `SalesTargetTest` |
| R10 | The median sales per day of past events are shown next to the target, to judge whether it is realistic | `SalesTarget::of()` | `SalesTargetTest` |
| R11 | Once the event has sales (imported or entered), the target shows what is **left to sell**, over the event and per **day left** (today included, so a mid-day import updates today's share), with what is already sold; once reached, « Objectif atteint » | `SalesTarget::of()`, `DateRange::daysLeftOn()`, `GetSalesTargetHandler` | `SalesTargetTest`, `DateRangeTest`, `EventApiTest`, e2e `events.spec.js` |
