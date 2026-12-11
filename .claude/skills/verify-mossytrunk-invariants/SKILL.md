---
name: verify-mossytrunk-invariants
description: "Checks mossytrunk's promises on stock and order figures: two requests at the same moment lose nothing, the stock adds up over any history, an order records what its lines add up to. Use before and after a change to src/Domain/Stock, src/Domain/Order, src/Domain/Purchasing, src/Domain/Discount, src/Application/Stock, Order, Purchasing, Product/MoveVariant or Integration/ImportSales, to a migration, or to transactions and locks."
---

# mossytrunk invariants

```
sh .claude/skills/verify-mossytrunk-invariants/check.sh
```

About 45 seconds. The first run also fetches the PHP packages. It needs Docker only: it starts its own Postgres with no published port, removes it at the end and keeps one volume (`formal-mossytrunk_vendor`). It reads the project and writes nothing in it. It ends with `PASS` (exit 0) or `FAIL` (exit 1).

Run part of it:

```
sh check.sh history                                     the histories only, 10 seconds
sh check.sh overlap                                     the pairs of requests only
sh check.sh overlap "place an order" "import a new sale"   one pair, explained step by step
SEED=7 HISTORIES=50000 sh check.sh history              other histories, or more of them
```

First see what moved since the last confirmed state (commit `3374683`):

```
git diff --stat 3374683 -- src/Domain src/Application src/Infrastructure/Persistence src/Presentation/Api migrations
```

## What is promised

| Promise, and the harm if it breaks | Code | Check |
| --- | --- | --- |
| **Two requests at the same moment give the same result as one after the other.** Otherwise a sale, a refund or a parcel silently disappears from the stock, or counts twice. | the handlers behind the 19 API calls in `overlap/Shop.php`, their SQL, the indexes | `overlap/`: real requests on a real Postgres |
| **The units on hand are what came in minus what went out, and the lots agree.** Otherwise the shops sell units that are gone, or hide units still there. | `StockItem`, `StockLot`, `StockCheck`, `StockKeeper`, `SupplierOrder`, `SupplierOrderStock` | `history/StockHistoryTest` |
| **What was paid for the stock is the cost of the units sold plus the cost of those left, to the cent, the oldest lot first.** Otherwise every margin and result is wrong. | `StockItem::withdraw`, `StockLot::take`, `Money::prorate` | same |
| **Deleting an order leaves the stock as if it had never been placed** (K7). Otherwise correcting a mistake makes a new one. | `StockKeeper::cancelSale`, `StockItem::cancelWithdrawal`, `cancelReturnOf` | same |
| **An order records what its lines add up to** (O20, O21), **and linking, splitting, merging or moving keeps its total.** Otherwise the turnover declared is not the one sold. | `Order`, `OrderLine`, `DiscountShares`, `CostAllocation`, `AppliedDiscount` | `history/OrderFiguresTest` |

## How each check works

**overlap.** Request 1 is stopped before one of its SQL statements, request 2 runs whole, request 1 goes on. This is done for every ordered pair of the 19 calls (361) and every statement of request 1. The database must end as after "1 then 2" or "2 then 1", or as after one alone when the other was refused. A request that meets a lock waits and runs after the other, so a lock added to the code makes its pairs pass.

**history.** Random short histories run on the real classes, with lists in memory for the repositories. 5000 histories a test, always the same ones for a given seed. A failing history is shortened before it is printed.

## Reading a failure

- `pairs that did not break before` : your change lets two requests hurt each other. Explain the pair with the command above. It prints the steps, then each figure expected and got.
- `pairs that no longer break` : you mended them. Take their lines out of `overlap/known.txt`.
- `History 99 of seed …` : numbered steps to replay, then what is wrong. `place 3 Lyon sticker 2` is order 3, two stickers at the Lyon event (`null` for an online sale). `print 4 841` is four prints paid 841 cents. A lot `2/5` has two units left of five.
- `MENDED` : a known finding below is gone. Do what the message says.
- `Order has public methods this check does not know` : add the method to the right list in `OrderFiguresTest`, and to `Till::apply` if it changes an order.
- `CHECK BROKEN`, or `The check itself is broken: « … » is refused on its own` : the URL, the body or the rules of that call changed. Mend the call in `overlap/Shop.php`.

**Real bug or mistake of the check?** Read the code along the printed steps.

- An overlap runs the real code, so a lost unit is real. It can only be a false alarm when the two results differ by something nobody reads, such as an order of rows. Then leave that column out in `Database::contents()`, and write why here.
- A history can be wrong where the check repeats a handler by hand: `Shelf` copies the order of calls of `PlaceOrderHandler`, `RefundOrderHandler`, `MoveVariantHandler`, `MergeSupplierOrdersHandler`. If the handler does otherwise, mend `Shelf`. If it does the same, the bug is real.

Never loosen a promise or add a line to `known.txt` to get a pass. Only the owner decides that a break is acceptable.

## When a change is intended

1. A new write request: add it to `Shop::calls()`, run, and read every new broken pair. Pairs with the same cause as finding 1 go in `known.txt` once the owner agrees.
2. A new way to change stock or an order: add a step to `Shelf::apply()` or `Till::apply()` and to the history generator of the test.
3. A changed rule in `docs/business/`: change the promise in the test and in the table above.
4. See the check fail once: break the new code on purpose, run, restore.
5. Move the coverage record forward.

## Coverage record

Confirmed at commit `3374683` on 2026-12-11: 361 pairs, 163 of them known to break; 8 tests, 3 of which print a known finding. Move this line and the commit above forward only after `check.sh` passes on the new commit and the findings were read again.

Each check was seen failing on a broken copy of the code:

| Break | What failed |
| --- | --- |
| the unique index on imported sales dropped | `import a new sale + import a new sale` |
| `StockItem::absorb` forgets the balance; `restate` does not rebalance; `moveLotsOf` forgets a lot | units on hand |
| `StockLot::take` rounds each unit alone | cost of the units |
| `cancelReturnOf` does nothing | deleting an order |
| `recordSales()` taken out of `splitLine`; postage not recorded; leftover cents dropped; shipping dropped by a merge | order figures |

With one lock per write request, all 361 pairs pass: the 163 have one cause.

## Known findings

1. **Nothing is locked** (163 pairs, `overlap/known.txt`). Every request reads the stock or the order, computes, and writes the result over whatever was saved meanwhile. An order of 2 saved while an import sells 1: 7 on hand instead of 6. The same refund sent twice by a double click: the units come back twice. The same two orders merged twice: 8 units and 32 € instead of 5 and 20 €.
2. **Two first sales of a product never stocked** (same cause): two `stock_item` rows, as no unique index forbids it. Every later order of that product then fails with `NonUniqueResultException`.
3. **Merging received parcels after a product was moved.** Parcel A brings 2 shirts. The shirts are moved onto another product: the stock follows, the parcel's line does not. Merging A into B finds no line for those units and takes them out of the stock.
4. **Deleting an order after an inventory.** An order of 1 is entered by mistake, the inventory counts 0, the order is deleted: 1 on hand, 0 on the shelf. The same happens to an order that only explained an inventory's gap, and to supplies taken off an order.
5. **A line sold for less than nothing.** 3 stickers carry an automatic discount, then the whole order is given. The gift is shared on the full prices, so the stickers get more discount than their price. The order's total is right; the sales per product are not.

## Scope, bounds, assumptions

- Two requests at a time, one stop point, one user, one workspace, one small shop. Three requests at once are not tried.
- Postgres at its default isolation, as in production. A request is stopped between statements, not inside one.
- The histories: up to 12 steps, 5 items, 2 events, 2 parcels; up to 3 orders and 8 changes each.
- Costs are checked while the stock stays positive: below zero the cost is an estimate (K4, K5), so there is no exact sum to hold.
- The 2 cents of tolerance on an imported discount (I8) are allowed.
- An imported sale naming one product twice at two prices is not generated.

## Left out, and why

- **Publishing the stock to the website during an import**: an ordering question between two apps. The website's own `verify-website-invariants` models it.
- **Workspaces kept apart**: `WorkspaceIsolationTest` already does it.
- **Etsy token refreshed twice at once**: the worst case is to connect again.
- **Two events edited at once**: a wrong text, seen at once.
- **Order and parcel references**: a unique index refuses a duplicate.
- **URSSAF periods and rates**: short arithmetic with tests on its edges.
- **Screens**: nothing there decides a figure.
