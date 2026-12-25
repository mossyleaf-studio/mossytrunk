---
name: verify-mossytrunk-invariants
description: "Checks mossytrunk's promises on stock and order figures: two requests at the same moment lose nothing, the stock adds up over any history, an order records what its lines add up to, and editing variants and formats loses no stock, price or label. Use before and after a change to src/Stock/Domain, src/Order/Domain, src/Purchasing/Domain, src/Discount/Domain, src/Stock/Application, src/Order/Application, src/Purchasing/Application, src/Product/Application/MoveVariant src/Integration/Application/ImportSales, src/Product/Domain, src/Product/Application/Variants, UpdateCategory, UpdateProduct, BatchUpdateProducts, OfferedVariants or CategoryFormats, DoctrineVariantRelabelling, src/Shared/Domain/VariantLabel or VariantRenaming, or the add, rename and remove of a design variant in src/Design/Application, to a migration, or to transactions and locks."
---

# mossytrunk invariants

```
sh .claude/skills/verify-mossytrunk-invariants/check.sh
```

About two minutes, five when other Docker stacks are busy. The first run also downloads the PHP packages. It needs Docker only: each run creates its own Compose project (`formal-mossytrunk-<pid>`: Postgres with no published port, network, `vendor` volume), so runs can go side by side, and removes all of it at the end, also when interrupted (a `SIGKILL` or a Docker crash leaves it behind). Only the `formal-mossytrunk-composer` volume is kept: the package download cache shared by all runs. It reads the project and writes nothing in it. It ends with `PASS` (exit 0) or `FAIL` (exit 1).

Run part of it:

```
sh check.sh history                                     the stock and order histories only, 10 seconds
sh check.sh edits                                       the variant and format edits only, under a minute
sh check.sh overlap                                     the pairs of requests only
sh check.sh overlap "place an order" "import a new sale"   one pair, explained step by step
SEED=7 HISTORIES=50000 sh check.sh history              other histories, or more of them
SEED=7 HISTORIES=8000 sh check.sh edits                 the same for the edits (1800 by default, LANES=6)
```

First see what moved in the covered code since the sync commit `1987c671` (see the coverage record below):

```
git diff --stat 1987c671 -- src migrations config
git log --oneline 1987c671.. -- src migrations config
```

## What is promised

| Promise, and the harm if it breaks | Code | Check |
| --- | --- | --- |
| **Two requests at the same moment give the same result as one after the other.** Otherwise a sale, a refund or a parcel silently disappears from the stock, or counts twice. | the 19 routes of `overlap/Shop.php`, listed with their handlers in the coverage record | `overlap/`: real requests on a real Postgres |
| **The units on hand are what came in minus what went out, and the lots agree.** Otherwise the shops sell units that are gone, or hide units still there. | `StockItem`, `StockLot`, `StockCheck`, `SaleStock`, `VariantStock`, `SupplierOrder`, `SupplierOrderStock` | `history/StockHistoryTest` |
| **What was paid for the stock is the cost of the units sold plus the cost of those left, to the cent, the oldest lot first.** Otherwise every margin and result is wrong. | `StockItem::withdraw`, `StockLot::consume`, `Money::prorate` | same |
| **Deleting an order leaves the stock as if it had never been placed** (K7). Otherwise correcting a mistake makes a new one. For an order that an inventory counted afterwards, the units on hand are compared, not the lots: the count's correction lot is sized by what the shelf held (K20). The count stays after the order was merged into another (sell, count, merge, delete), after units were merged into its line after the count (those go back, the counted ones stay: sell, count, sell, merge into the line, delete) after its return lot followed a variant move (sell, refund, count, move, delete), and a gap it shaped is recomputed: the inventory's line grows by its units and later orders of the event that took stock are explained by it (sell, count, sell, delete the first), a classed line gets the units a deleted order explained back (sell, count, sell, class the gap, delete the second), a refunded order's return kept by a later inventory narrows that inventory's gap (sell, count, refund, count, sell, delete the first), and an order taken on an item that an inventory of the item it was moved onto counted gives its units back (sell, count the other item, move, delete). | `SaleStock::cancelSales`, `WithdrawalCancellation`, `StockItem::cancelWithdrawal`, `cancelReturnOf` | same |
| **An order records what its lines add up to** (O20, O21), **an imported order's total is what the service charged (I8), and linking, splitting, merging or moving keeps its total.** Otherwise the turnover declared is not the one sold. | `Order`, `OrderLine`, `DiscountShares`, `CostAllocation`, `AppliedDiscount` | `history/OrderFiguresTest` |
| **An edit of variants or formats makes no unit appear or disappear, unless a rule says so** (K1, P22, P27, D13): a label still sold keeps its units, a renamed one carries them, the first variant or format takes over what was held, a product without labels left keeps them all, a combination that is gone gives them to its format or its variant when still sold alone; only a label taken off takes its units with it. A restock, a sale or a count changes its own item and nothing else. Otherwise the shops sell units that are gone, or lose those on the shelf. | `SoldVariants`, `FirstVariantMove`, `RecombinedProducts`, `VariantStock::followVariants`, `VariantCombinations` | `edits/`: real requests on a real Postgres |
| **After every step, each unit in stock has a label its product sells, spelled as it sells it, one item per label ignoring case.** Otherwise units are there but cannot be sold or counted. | same, `DoctrineVariantRelabelling`, `VariantLabel` | same |
| **A format that stays keeps its price, price history and channel prices** (P29); a first format, or a variant that becomes a format, gets those of the product; the last format leaves those of the cheapest. Otherwise the shops charge a wrong price and margins are wrong. | `FormatPrices`, `CategoryFormats`, `OfferedVariants` | same |
| **A refused edit changes nothing, and no edit makes the app fail.** Otherwise half an edit stays. | `RequestTransaction`, the edit handlers | same |

## How each check works

**overlap.** Request 1 is stopped before one of its SQL statements, request 2 runs whole, request 1 goes on. This is done for every ordered pair of the 19 calls (361) and every statement of request 1. The database must end as after "1 then 2" or "2 then 1", or as after one alone when the other was refused. A request that meets a lock waits and runs after the other, so a lock added to the code makes its pairs pass.

**history.** Random short histories run on the real classes, with lists in memory for the repositories. 5000 histories a test, always the same ones for a given seed. Eight fixed sequences (sell, count, merge, delete; the same with supplies; sell, count, sell, merge into the line, delete; sell, refund, count, move, delete; sell, count, sell, delete the first; sell, count, sell, class the gap, delete the second; sell, count, refund, count, sell, delete the first; sell, count the other item, move, delete) hold what a random history cannot reach, because it skips deleting an order an inventory counted. A failing history is shortened before it is printed.

**edits.** Random histories of restocks, sales, counts and every variant and format edit (add, rename, remove a format of a category or a variant of a design; tick and untick on a product without a design, as the product form composes its labels; change its category; batch add, remove, and remove one label while adding another; sell a format alone on a designed product, a quarter of the histories starting with one named like a design variant), played as signed-in requests on the real app and Postgres, because renames are raw SQL. The shop: categories with formats `15x15`/`A4`, `38`/`40` and none, a second channel with its own prices, two products without a design and a design in two categories. After each accepted step the units and prices are compared with what the rules give from the state read before it (`edits/Rules.php` calls none of the classes under test); after a refused one, the whole database with the one before. The run fails when a kind of step of `Steps::KINDS` is never accepted. Sales happen at one event and counts at another, so that no count explains a sale (K14).

## Reading a failure

- `pairs that did not break before` : your change lets two requests hurt each other. Explain the pair with the command above. It prints the steps, then each figure expected and got.
- `pairs that no longer break` : you mended them. Take their lines out of `overlap/known.txt`.
- `History 99 of seed …` under `edits:` : each line is the step, then the request it sent (`refused 422` when the app refused it). Replay them in order on the shop above.
- `History 99 of seed …` : numbered steps to replay, then what is wrong. `place 3 Lyon sticker 2` is order 3, two stickers at the Lyon event (`null` for an online sale). `print 4 841` is four prints paid 841 cents. A lot `2/5` has two units left of five.
- `MENDED` : a known finding below is gone. Do what the message says.
- `Order has public methods this check does not know` : add the method to the right list in `OrderFiguresTest`, and to `Till::apply` if it changes an order.
- `CHECK BROKEN`, or `The check itself is broken: « … » is refused on its own` : the URL, the body or the rules of that call changed. Mend the call in `overlap/Shop.php`.

**Real bug or mistake of the check?** Read the code along the printed steps.

- An overlap runs the real code, so a lost unit is real. It can only be a false alarm when the two results differ by something nobody reads, such as an order of rows. Then leave that column out in `Database::contents()`, and write why here.
- A history can be wrong where the check repeats a handler by hand: `Shelf` copies the order of calls of `OrderPlacement` (used by `PlaceOrderHandler` and the import), `RefundOrderHandler`, `SalesHistoryMove` (called by `MoveVariantHandler`), `MergeSupplierOrdersHandler`. If the handler does otherwise, mend `Shelf`. If it does the same, the bug is real.

Never loosen a promise or add a line to `known.txt` to get a pass. Only the owner decides that a break is acceptable.

## When a change is intended

1. A new write request: add it to `Shop::calls()`, run, and read every new broken pair. A pair that breaks means the request misses the lock: mend the code, not `known.txt`.
2. A new way to change stock or an order: add a step to `Shelf::apply()` or `Till::apply()` and to the history generator of the test. A new way to edit variants or formats: a step in `edits/Steps.php` (`WEIGHTS`, `step()`, `call()`, `KINDS`) and its rule in `edits/Rules.php`.
3. A changed rule in `docs/business/`: change the promise in the test and in the table above.
4. See the check fail once: break the new code on purpose, run, restore.
5. Move the coverage record forward.

## Coverage record

Sync commit: **`1987c671`** (main, 2026-12-17). At that commit the three checks below were confirmed to describe the code: the covered files were diffed from the previous sync commit, each change was read, `check.sh` passed (361 pairs, none broken; 15 tests, 1 of which prints a known finding), and each check was seen failing on a scratch break of the real code.

Move the sync commit forward only after you confirmed that the verification describes the code at the new commit: diff the files below from the sync commit, read each change, mend the harness from the code (never to get a pass), run `check.sh`, and see each check you mended fail on a scratch break. Record a commit of `main`: branch commits are squashed away on merge. Leave the sync commit where it is for a check you could not bring back in line, and say so.

**overlap** (`overlap/`): every table of the database after each pair, on a real Postgres with the real migrations.

| Call in `Shop::calls()` | Controller (`src/<Context>/Presentation/Api/`) | Handler (`src/<Context>/Application/`) |
| --- | --- | --- |
| place an order, place an order for a never-stocked product | `Order/…/PlaceOrderController` | `PlaceOrder/PlaceOrderHandler`, `OrderPlacement` |
| refund an order | `Order/…/RefundOrderController` | `RefundOrder/RefundOrderHandler` |
| delete an order | `Order/…/DeleteOrderController` | `DeleteOrder/DeleteOrderHandler` |
| merge two orders | `Order/…/MergeOrdersController` | `MergeOrders/MergeOrdersHandler` |
| grant a discount | `Order/…/GrantOrderDiscountController` | `GrantOrderDiscount/GrantOrderDiscountHandler` |
| add supplies to an order | `Order/…/AddOrderSuppliesController` | `AddOrderSupplies/AddOrderSuppliesHandler` |
| take a supply off an order | `Order/…/RemoveOrderSupplyController` | `RemoveOrderSupply/RemoveOrderSupplyHandler` |
| link a product to a line | `Order/…/IdentifyOrderLineController` | `IdentifyOrderLine/IdentifyOrderLineHandler` |
| split a line | `Order/…/SplitOrderLineController` | `SplitOrderLine/SplitOrderLineHandler` |
| restock by hand | `Stock/…/RestockController` | `Restock/RestockHandler` |
| count the stock | `Stock/…/TakeStockCheckController` | `TakeStockCheck/TakeStockCheckHandler` |
| receive a parcel | `Purchasing/…/ReceiveSupplierOrderController` | `ReceiveSupplierOrder/ReceiveSupplierOrderHandler` |
| correct a received parcel | `Purchasing/…/ReviseSupplierOrderController` | `ReviseSupplierOrder/ReviseSupplierOrderHandler` |
| merge two received parcels | `Purchasing/…/MergeSupplierOrdersController` | `MergeSupplierOrders/MergeSupplierOrdersHandler` |
| delete a parcel not received | `Purchasing/…/DeleteSupplierOrderController` | `DeleteSupplierOrder/DeleteSupplierOrderHandler` |
| import a new sale, import a cancellation | `Integration/…/ImportSalesController` | `ImportSales/ImportSalesHandler` (with `FakeWebsiteGateway`) |
| move a product onto another | `Product/…/MoveVariantController` | `MoveVariant/MoveVariantHandler`, `SalesHistoryMove` |

And what serializes them, in `src/Shared/Infrastructure/Persistence/Doctrine/`: `RequestTransaction`, `RequestWorkspaceLock::__invoke`, `WorkspaceLock::take`, `DoctrineAtomicChange::apply`; the indexes and foreign keys of `migrations/` and `DeclaredForeignKeys`.

**StockHistoryTest** (`history/Shelf.php`): the real classes, repositories in memory.

- `src/Stock/Application/SaleStock.php`: `withdraw`, `giveBack`, `takeBack`, `cancelSales`; `VariantStock.php`: `move`.
- `src/Purchasing/Application/SupplierOrderStock.php`: `follow`, `moveInto`, and `SupplierOrderLinesMove.php` (the lines follow a moved product), with `src/Order/Application/MissingCosts.php` and `RevisedLotCosts.php`.
- `src/Stock/Domain/StockItem.php`: `open`, `receive`, `withdraw`, `cancelWithdrawal`, `takeBack`, `cancelReturnOf`, `correctTo`, `absorb`, `restate`, `moveLotsOf`, `remainingValue`; `returnsOf`, `StockLots.php` (the FIFO ledger behind them); `StockLot.php`: `consume`, `refill`, `revisedAs`, `remainingValue`; `StockCheck.php`: `take`, `widen`, `narrow`, with `StockCheckLine.php`, `Narrowing.php`, `ReturnedUnits.php` and `StockCount.php`; `ItemMoves.php`; `src/Stock/Application/CountedGap.php`, `LaterTakings.php`, `MovedTakings.php`, `WithdrawalCancellation.php`, `StockHistory.php`; `src/Order/Domain/Takings.php`, `Taking.php`; `LotRevision.php`.
- `src/Purchasing/Domain/SupplierOrder.php`: `place`, `receive`, `revise`, `absorb`, with `SupplierOrderLine.php`.
- `src/Order/Domain/Order.php`: `place`, `imported`, `refund`, `useSupply`, `returnSupply`, `moveSales`, `costOfGoods`, `suppliesCost`.
- `src/Shared/Domain/Money.php`: `prorate`, `add`, `sum`.
- The order of calls copied from `src/Order/Application/OrderPlacement.php`, `RefundOrder/RefundOrderHandler.php`, `OrderDeletion.php` (used by `DeleteOrderHandler`), `RemoveOrderSupply/RemoveOrderSupplyHandler.php`, `src/Product/Application/MoveVariant/SalesHistoryMove.php`, `src/Purchasing/Application/MergeSupplierOrders/MergeSupplierOrdersHandler.php`.

**OrderFiguresTest** (`history/Till.php`): the real classes.

- `src/Order/Domain/Order.php`: every public method, sorted in `OrderFiguresTest` into changes, changes with no figure, and reads; those in `CHANGES_IN_THE_HISTORIES` run in `Till::apply()`.
- `src/Order/Domain/OrderLine.php`, `OrderSupply.php`, `OrderMerge.php` (`canAbsorb`, `absorb`), `DiscountShares.php`, `Basket.php`, `ImportedReceipt.php`, `ImportedSales.php`.
- `src/Shared/Domain/CostAllocation.php`, `AppliedDiscount.php`, `Money.php`; `src/Stock/Domain/LotRevision.php` (`newCostOf`).

**edits** (`edits/`): checked at **`9df3657a`** (main, 2026-12-24), with its fixes below. `src/Product/Application/Variants/`, `UpdateCategory/`, `UpdateProduct/`, `BatchUpdateProducts/`, `OfferedVariants.php`, `CategoryFormats.php`; `src/Product/Domain/` (`VariantCombinations`, `ProductVariants`, `Category`, `ProductPrices`, `FormatPrices`, `PriceHistory`); `DoctrineVariantRelabelling.php`; `src/Shared/Domain/VariantLabel.php` and `VariantRenaming.php`; `AddDesignVariant/`, `RenameDesignVariant/`, `RemoveDesignVariant/` of `src/Design/Application/`; `src/Stock/Application/VariantStock.php::followVariants`; `RequestTransaction`.

| Old defect put back | What failed |
| --- | --- |
| #678: a design variant rename also renames a format of the same name sold alone | lost format, after the variant and the format « 8x8 » are added and the format is sold alone |
| #582: `VariantStock::follow` drops its `partStillSold` branch | units, after a restock and a product that moves to a category without its formats |
| #584: `FormatPrices::spread` copies `$base` without `$baseChannels` | channel prices, after a product without formats moves to a category with formats |
| `SoldVariants::follow` does not respell | stock under the old spelling, after a restock and a batch edit that types a format again in another case |

Found by it and fixed: a label typed again in another case left its stock under the old spelling, and the next sale opened a second item, from the product form and from the batch edit (the items already split are merged by `Version20261226090000`); a format renamed to the name of a variant made it a format without the product's channel price.

Each check was seen failing on a broken copy of the code (the first three at `1987c671`, the others when the checks were written):

| Break | What failed |
| --- | --- |
| `RequestWorkspaceLock` returns before `take()` | 160 of the 361 pairs |
| `OrderDiscountDesk::splitLine` without `recordFigures()` | order figures (subtotal recorded short) |
| `StockItem::cancelReturnOf` does nothing | units on hand, deleting an order |
| `OrderLine::copyInto`, `OrderSupply::copyInto` and `StockLot::copyFor` without the marker kept | units on hand after sell, count, merge, delete and after the variant move |
| the unique index on imported sales dropped | `import a new sale + import a new sale` |
| `StockItem::absorb` forgets the balance; `restate` does not rebalance; `moveLotsOf` forgets a lot | units on hand |
| `StockLot::consume` rounds each unit alone | cost of the units |
| `recordFigures()` taken out of `splitLine`; postage not recorded; leftover cents dropped; shipping dropped by a merge | order figures |

Every write request holds its workspace's advisory lock (`WorkspaceLock`), so all 361 pairs pass and `overlap/known.txt` is empty.

## Known findings

None at the moment.

## Scope, bounds, assumptions

- Two requests at a time, one stop point, one user, one workspace, one small shop. Three requests at once are not tried.
- Postgres at its default isolation, as in production. A request is stopped between statements, not inside one.
- The edits: up to 14 steps, on the shop above. Not in them: past orders' labels, discounts and costs after an edit, supplier orders, refunding, deleting or merging orders, moving a variant (`StockHistoryTest`), imports, archiving, attaching a product to a design, deleting a product or a category. Product edits send no channel price and no price for a new format.
- The histories: up to 12 steps, 5 items, 2 events, 2 parcels; up to 3 orders and 8 changes each.
- Costs are checked while the stock stays positive: below zero the cost is an estimate (K4, K5), so there is no exact sum to hold.
- The 2 cents of tolerance on an imported discount (I8) are allowed.
- An imported sale naming one product twice at two prices is not generated.

## Left out, and why

- **Publishing the stock to the website during an import**: an ordering question between two apps. The website's own `verify-website-invariants` models it.
- **Workspaces kept apart**: `WorkspaceFiltersTest` already does it.
- **Etsy token refreshed twice at once**: the worst case is to connect again.
- **Two events edited at once**: a wrong text, seen at once.
- **Order and parcel references**: a unique index refuses a duplicate.
- **URSSAF periods and rates**: short arithmetic with tests on its edges.
- **Screens**: nothing there decides a figure.
- **Console commands**: `app:*` commands that write (`CoverRuleDiscountsCommand`) run their handler through `AtomicChange` since #250, so they take the same lock; a command overlapping a request is not tried here. `WorkspaceLockTest` covers it.
- **Other write routes** (withdraw a discount, postage, channel charges, missing costs, deleting a selection, dismissing a count line, catalogue imports, linking a service item…): not in `Shop::calls()`. `RequestWorkspaceLock` takes the lock for every signed-in write, which the 19 calls prove, but their own SQL is not tried pair by pair.
- **Amounts read from SumUp and Etsy** (`Money::fromDecimal`, `EtsyMoney`, #253): the overlap starts from an `ExternalSale` already in cents. Their unit tests cover the parsing.
