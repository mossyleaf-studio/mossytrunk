# Stock

Every **sellable item** — a (product, variant) tuple, or the product alone when it has no variants — has its own stock.
Stock is made of **lots**: units received together at one cost. Sales always take units from the **oldest lot first** (FIFO),
so the cost of what was sold is what those units really cost.

| Field | Meaning |
|---|---|
| `onHand` | Units in stock. **May go negative** (units sold before being recorded in stock): the UI shows a « Négatif » badge |
| `lots` | Received units: quantity, remaining, total cost, received date, origin (Achat, Commande fournisseur, Inventaire, Retour de commande) |
| `lastUnitCost` | Unit cost of the last purchase (Achat or Commande fournisseur) |
| `Product::lowStockThreshold` | « Alerte stock bas », per product, default 10, ≥ 0 |

Model: `src/Stock/Domain/StockItem.php`, `StockLot.php`, `StockCheck.php`, `StockCheckLine.php`; application service `src/Stock/Application/StockKeeper.php`.

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| K1 | One stock per sellable item (validated by `Product::sellable()`), **at most one row per product and variant**: the database refuses a second one (unique index `stock_item_product_variant_uniq`, `NULLS NOT DISTINCT` so a product without variants has one too), whatever two simultaneous first sales do; it belongs to the product's workspace and disappears with the product or when its variant is removed. A unique product given variants (edit or batch edit) keeps its stock on its first variant; a product losing all its variants keeps their stock as its own | `StockItem::open()`, `StockKeeper::followVariants()`, FK `ON DELETE CASCADE`, `StockItem` unique constraint | `StockItemTest`, `StockUseCasesTest`, `BatchUpdateProductsTest`, `StockItemUniquenessTest` |
| K2 | **Restocking** (by hand, or by receiving a [supplier order](supplier-orders.md)) adds a lot: quantity ≥ 1, total paid ≥ 0; unit cost = total / quantity. The product's buying price becomes that unit cost (last purchase price) | `StockItem::receive()`, `RestockHandler`, `Product::bought()` | `StockItemTest`, `StockUseCasesTest` |
| K3 | Sales take units from the lot received first (then by id). A lot's unit costs always add up to exactly what was paid for it (cents spread by rounding the running total) | `StockItem::withdraw()`, `StockLot::consume()` | `StockItemTest` |
| K4 | Selling more than the stock is allowed: `onHand` goes negative and the missing units cost the **last purchase price**, or the product's buying price if it was never bought | `StockItem::withdraw()` | `StockItemTest`, `StockUseCasesTest` |
| K5 | A lot received while the stock is negative first covers the units already sold (they are not charged twice) | `StockItem::receive()` | `StockItemTest` |
| K6 | Placing an order (manual or imported) takes its units from stock and stores the resulting **total cost on each order line**; imported sales are taken oldest first | `StockKeeper::withdraw()`, `OrderPlacement` (called by `PlaceOrderHandler` and `ImportSalesHandler`) | `StockUseCasesTest`, `ImportSumUpSalesTest` |
| K7 | **Deleting** an order (a mistake: one or ticked ones) erases its withdrawal as if it never happened: its units go back into the lots they were taken from (the most recently consumed ones, so FIFO stays as if the sale never existed), no lot is added, and the return of a refunded order is erased too. **Refunding** an order keeps its sale and takes its units back as a « Retour de commande » lot at their sale cost, dated at the refund and linked to the order | `StockItem::cancelWithdrawal()`, `cancelReturnOf()`, `takeBack()`, `StockKeeper::cancelSale()`, `takeBack()`, `OrderDeletion`, `RefundOrderHandler` | `StockItemTest`, `StockUseCasesTest` |
| K8 | Moving a variant moves its stock (lots and balance) to the target item | `StockKeeper::move()`, `StockItem::absorb()` | `StockItemTest`, `StockUseCasesTest` |
| K9 | **Stock bas** when `onHand ≤ threshold` (per variant; the product is flagged when any variant is). **Stock vide** (red) when `onHand = 0`, **Négatif** when `onHand < 0` | `StockItem::isLowAt()`, `ProductStock` | `StockItemTest`, `StockUseCasesTest` |
| K10 | The product's **stock cost** is the average unit cost of the units left in stock, or its buying price when nothing is left; the product list's margin uses it | `ProductStock::of()` | `StockUseCasesTest` |

## Inventory after an event (Inventaire)

| # | Rule | Where | Tests |
|---|---|---|---|
| K11 | An inventory belongs to an event and counts at least one item, each at most once; counts are ≥ 0. Expected = `onHand` when counting | `StockCheck::take()` | `StockCheckTest` |
| K12 | Counting corrects the stock at once: fewer units are withdrawn FIFO (their cost is the loss), more units are added as an « Inventaire » lot at the next unit cost | `StockItem::correctTo()` | `StockItemTest` |
| K13 | Missing units are **unexplained**: the event shows « Commande manquante probable » with the units and the sales they represent (units × selling price) | `StockCheckLine::unexplained()`, `StockCheckView`, `ListEventsHandler` | `StockCheckTest`, `StockUseCasesTest` |
| K14 | An order later added to that event first **explains** those units instead of taking them from stock again; their cost is the loss recorded by the inventory | `StockCheck::explain()`, `StockKeeper::withdraw()` | `StockCheckTest`, `StockUseCasesTest` |
| K15 | « Classer l'écart » (breakage, loss, gift) clears what remains unexplained on a line; surplus lines are informational | `StockCheck::dismiss()` | `StockCheckTest`, `StockUseCasesTest` |
| K16 | A supply added to an order is withdrawn like a sale (event's inventory gaps first, then FIFO) and shows as « Utilisée pour une commande » in the product's movements; removing it or deleting the order puts the units back | `StockKeeper::withdraw()`, `giveBack()`, `GetProductHandler` | `OrderSuppliesTest` |
| K17 | An inventory line counting a **supply** never flags a missing order: its missing units not explained by later orders' supplies are **consumed** at the event (flyers taken at the stall…), cost of the first missing units (FIFO), and lower that event's result (R6). « Classer l'écart » does not apply to it | `StockCheckLine::isSupply()`, `flagged()`, `consumed()`, `consumedCost()`, `StockCheck::consumedSupplies()` | `StockCheckTest`, `StockUseCasesTest`, `stock.spec.js` |
| K18 | **Stock left to sell**: for each article (not supplies), each offered variant with stock > 0 counts its units at the selling price (main channel) → potential turnover; URSSAF on it (A2 rate) and what those units cost (remaining lot value) give the **potential revenue** = turnover − URSSAF − stock cost. Negative stock counts 0. Shown on Comptabilité (all products), on Produits (the products shown, following the filters) and on a product's page | `StockPotential`, `GetStockPotentialHandler`, `ProductStock`, `ReportedProducts` | `StockPotentialTest`, `StockApiTest` |
| K19 | A supplier order received after an inventory count adds its units to the counted units: the counted units stay on hand and the reception's lot comes after the « Inventaire » lot | `StockItem::restate()` | `StockItemTest` |
| K20 | **Deleting an order** (or taking one of its supplies off) gives back to stock only the units taken **after the item's last inventory**: an inventory counted the units taken before it, so those stay as counted (the count is the truth); the return of a refunded order is erased only when it came after that inventory. Units the order explained at an inventory (K14, K17) go back to that inventory's line as unexplained again, not to stock. « After » compares the inventory with the moment each batch of units was taken: an order line or supply holds its **takings** (`Takings`: a list of `{takenWith, quantity}`, one per moment, summing to the quantity), and a stock lot holds the moment it was received (`receivedWith`). Units added to an existing line or supply (a merged order's line of the same item and price, O14; a moved variant joining a line of the same price; units added to a supply) keep the moment they were taken: the line still shows one quantity, its takings keep the batches apart. Releasing follows the takings **latest first**: on a deletion each batch is judged on its own moment, so the units taken after the inventory go back to stock (or to the inventory's line as unexplained again) and those taken before it stay counted. A copy made by merging orders or moving a variant gets a new id but keeps every taking, so units counted at an inventory stay counted whatever happens to their rows afterwards (rows merged before this rule carried one moment, the row's own creation, which for a copied row is the merge time: the migration recovers the real moment of a row copied from an imported order when the order holds exactly one other imported sale than its own (created more than a second from the order) and the row is more recent than the order and every sale: its moment is that sale's, the moment the absorbed order took its stock; rows added to a twin line, rows of manual orders and ambiguous merges stay approximate; on production's data of 2026-12-17 the migration recovers none: 4 order lines and 4 supplies come from orders with several imported sales and all stay approximate). Limits: a line already classed with « Classer l'écart » does not get its explained units back, and a deleted order that shaped an inventory's gap does not change what later orders explained | `WithdrawalCancellation`, `StockItem::countedAfter()`, `cancelReturnOf()`, `StockCheckLine::release()`, `Takings`, `OrderLine::takings()`, `OrderSupply::takings()`, `StockLot::receivedWith()` | `StockUseCasesTest`, `TakingsTest`, `StockCheckTest`, `StockItemTest`, `history/` of `verify-mossytrunk-invariants` |
| K21 | **Moving a product or a variant onto another** (`MoveVariant`) also moves the inventory lines that count it, dismissed ones included, whatever the event: the line takes the target's product, variant, label and supply flag, so the target's later orders explain its gap (K14, K17) and a deleted order releases it again (K20). | `StockKeeper::move()`, `StockCheck::move()`, `StockCheckLine::moveTo()`, `StockCheckRepository::countingProduct()` | `StockUseCasesTest`, `StockCheckTest` |

## Use cases & API

| Use case | Endpoint |
|---|---|
| `Restock` | `POST /api/stock/restock` `{productId, variant, quantity, totalPaid}` |
| `GetProductStock` | `GET /api/products/{id}/stock` (per item: onHand, low, negative, lots newest first) |
| `GetStockPotential` | `GET /api/accounting/stock-potential` → `{units, turnover, stockCost, urssaf, revenue}` (products also carry `potential`) |
| `GetStockSheet` | `GET /api/events/{id}/stock-sheet` (every item with its stock, what the event sold and whether it is a supply; supplies stay listed when the sheet shows only what the event sold) |
| `TakeStockCheck` | `POST /api/events/{id}/stock-checks` `{items: [{productId, variant, counted}]}` |
| `ListStockChecks` | `GET /api/events/{id}/stock-checks` |
| `DismissDiscrepancy` | `POST /api/stock-checks/{id}/lines/{lineId}/dismissal` |

## UI

- **Produits**: « Réserve » column with « Stock bas » / « Stock vide » / « Négatif » badges left of the count (variant detail in the tooltip; same badges on the product page and in the stock history, `StockBadge`), « Coût » = stock cost, filter « produits en stock bas » (`?stock=bas`), row actions « Réapprovisionner » and « Historique de la réserve » (lots strip, oldest first, and lot table). The product form has « Alerte stock bas ».
- **Événement**: « Faire l'inventaire » (past or ongoing events) opens `/events/{id}/stock-check`; a warning banner lists unexplained units with « Classer l'écart ». The events comparison table shows a warning icon.
- **Carnet de bord**: a notice counts products in low or negative stock.
