# MossyTrunk — business documentation

MossyTrunk helps a small creative business that sells at **events** (conventions, markets) manage its sales.
Module 1 = **Order Management**. This folder is the reference for business rules: each page lists the rules,
**where they are modelled** in the code and **which tests** cover them. Update it in the same commit as any rule change.

## Pages

| Page | Covers |
|---|---|
| [accounts.md](accounts.md) | Users, workspaces, sign-in with mossyleaf accounts |
| [changelog.md](changelog.md) | « Nouveautés » page: the GitHub releases of the repository, read server-side, cached one hour |
| [products.md](products.md) | Catalogue, variants, the (product, variant) tuple, buying price = last purchase price (0 = never bought) |
| [channels.md](channels.md) | Sales channels (markets, online shops) with their own prices and orders, main channel = selling price, batch pricing between channels |
| [supplies.md](supplies.md) | Supplies (packaging, flyers): stocked like products, never sold |
| [events.md](events.md) | Events and their status, application dates, periods in Europe/Paris, no overlap, expenses |
| [orders.md](orders.md) | Orders, auto-link to the event, lines & snapshots, totals, margin |
| [discounts.md](discounts.md) | Discount rules (conditions, action, validity) and the automatic calculation |
| [event-report.md](event-report.md) | Profitability of an event: Dépenses, Commandes, URSSAF, Total |
| [dashboard.md](dashboard.md) | Results per month and per year |
| [product-reports.md](product-reports.md) | Product report: best sellers with units sold at full price or discounted; per-product verdicts with their reason (ABC class, quadrant in its category, stock cover) |
| [stock.md](stock.md) | Stock per sellable item in FIFO lots, low stock, inventory after an event and missing orders |
| [references.md](references.md) | Reference formats per kind (orders, supplier orders, products): tags, numbering, renumbering existing items |
| [supplier-orders.md](supplier-orders.md) | Suppliers, supplier orders, reception into stock at the real unit cost |
| [designs.md](designs.md) | Designs, their variants and collections, declined onto categories and validated into products |
| [planning.md](planning.md) | Release planning of collections and designs: backward chain of dated steps, event ready-by margin, restocks, Planning page |
| [commissions.md](commissions.md) | Custom work: customers (private persons and businesses) with their legal details, commissions with their lines, payment |
| [accounting.md](accounting.md) | URSSAF declarations per month or quarter, yearly Artiste-auteur declaration of commissions, CSV export of orders |
| [imports.md](imports.md) | Connected services, the generic sales import (event or online, unknown items created or linked by hand) |
| [etsy-import.md](etsy-import.md) | Etsy specifics: shop connection, paid receipts, listings |
| [sumup-import.md](sumup-import.md) | SumUp specifics: payments read, categories, free amounts, variants, payment method |
| [website-import.md](website-import.md) | The studio's own website: orders of its shop read by address and token, SKU matching, no private network, neutral errors; catalogue and stock published to the shop (full replace, sales imported first) |

## Glossary (UI term → code)

| UI (FR) | Code | Meaning |
|---|---|---|
| Espace de travail | `Identity\Domain\Workspace` | One business and all its data |
| Utilisateur | `Identity\Domain\User` | Person signing in with their mossyleaf account |
| Produit | `Product\Domain\Product` | Real item sold; unique reference |
| Catégorie | `Product\Domain\Category` | Print, Sticker…; product shown as « {category} {nom} » |
| Format | the category's `variants` | A size or finish of the category (15x15, A4, mat, holo) |
| Variante | the option part of `Product::$variants`, `Design\Domain\DesignVariants` | How the design is drawn (vert, rouge): declared on the design, or typed on a product without one |
| Variante vendue | `Product::$variants` (strings, composed by `Shared\Domain\VariantLabel`) | A format, a variante, or a combination « 15x15 · vert »; none = *produit unique* |
| Article vendable | `Shared\Domain\SellableItem` | Validated (product ULID, variant) tuple + prices at sale time |
| Marché / salon (événement) | `Event\Domain\Event` | Convention/market with an inclusive day period and a location |
| Dépense | `Event\Domain\Expense` | Money spent for an event |
| Don | `Event\Domain\Donation` | Money given at an event without a sale (donation box, support): raises its result, not its turnover nor URSSAF |
| Commande | `Order\Domain\Order` | A sale during an event |
| Ligne de commande | `Order\Domain\OrderLine` | Quantity of one tuple, with name/price/cost snapshots |
| Remise | `Discount\Domain\DiscountRule` | Conditions (quantity of a category or product) + action (prix fixe, remise en € ou en %) + validity period |
| Condition | `Discount\Domain\DiscountCondition` | `quantity × product` or `quantity × category` |
| Remise appliquée | `Shared\Domain\AppliedDiscount` | `{label, amount, ruleId}` snapshot stored on an order |
| Sous-total / Total | `RecordedFigures::subtotal()` / `total()` | Before / after discounts |
| Coût d'achat | `RecordedFigures::costOfGoods()` | Σ line costs (units taken from stock, oldest lot first) |
| Réserve (stock) | `Stock\Domain\StockItem` | Units of one sellable item, in lots |
| Lot | `Stock\Domain\StockLot` | Units received together at one cost |
| Canal de vente | `Sales\Domain\SalesChannel` | Where products are sold (Marché, En ligne or Vente directe), with its prices and orders; the main one carries the selling price |
| Fourniture | `Product\Domain\Product` (`ProductKind::Supply`) | A stocked product that is used up, never sold (packaging, flyers) |
| Format de référence | `Reference\Domain\ReferenceFormat` | How a workspace writes the references of one kind of item (text + tags, next number) |
| Client (commissions) | `Commission\Domain\Customer` | Private person or business who orders custom work |
| Commission | `Commission\Domain\Commission` | Custom work of one customer, with its lines, paid or not; never an order |
| Fournisseur | `Purchasing\Domain\Supplier` | Who products are bought from |
| Commande fournisseur | `Purchasing\Domain\SupplierOrder` | Purchase from a supplier: ordered, then received into stock |
| Design / Collection | `Design\Domain\Design`, `DesignCollection` | Illustration being worked on (« sur l'établi »), alone or in a collection; « sorti de l'atelier » once validated |
| Déclinaison | `Design\Domain\Rendition` | A design on a category, with its formats and prices; becomes one product on validation |
| Sortie / étape de sortie | `Planning\Domain\Release`, `PlanningSettings`, `ScheduledStep` | Release date or event of a collection or design, with its dated steps; the workspace's planning settings pre-fill the steps and set the default ready-by margin |
| Déclaration URSSAF | `Accounting\Domain\UrssafDeclaration` | A month or quarter marked declared, with the turnover declared |
| Déclaration Artiste-auteur | `Accounting\Domain\ArtistAuthorDeclaration` | A calendar year of commissions marked declared, with the gross amount declared |
| Service connecté | `Integration\Domain\ServiceConnection` | An external service (SumUp, Etsy, the studio's website…) added to the workspace, with its access and import options |
| Article à associer | `Integration\Domain\ExternalItem` | A service item not matched to a product, waiting to be linked |
| Inventaire | `Stock\Domain\StockCheck` | Count after an event; missing units flag a probable missing order |
| Chiffre d'affaires | `SalesFigures::$turnover` | Σ order totals of an event |
| Taux de cotisations | `Shared\Domain\YearlyContributionRates` | Per year, the rate on sales (URSSAF) and on commissions (Artiste-auteur), set in Paramètres |
| Résultat | `SalesFigures::$result` | Turnover − cost of goods − expenses − URSSAF |

## Cross-cutting conventions

- **Workspaces**: every product, category, event, order and discount belongs to one workspace; users only ever see and change the data of their own workspace, and uniqueness rules apply within a workspace (see [accounts.md](accounts.md)).
- **Money** is integer cents (`Shared\Domain\Money`); a decimal amount typed or read in euros becomes cents through `Money::fromDecimal`, which parses its digits and rounds half a cent up, never through a float; the API exchanges cents; the UI shows `12,50 €`.
- **Dates**: business time zone is Europe/Paris (`BusinessTime::ZONE`). Events are whole days; orders are stored with their time zone.
- **Identifiers**: ULIDs everywhere (`symfony/uid`, stored as PostgreSQL `uuid`).
- **Business rule violations** throw `Shared\Domain\Exception\DomainException` subclasses (one class per violation, under `<Context>/Domain/Exception/`) with French user-facing messages, returned as HTTP 422 (`404` for `NotFound`).
- **Unique constraints** are the backstop of every uniqueness rule: a check-then-insert race that reaches one is answered 409 with the translated `conflict.<constraint name>` message of `translations/exceptions+intl-icu.*.yaml` (`conflict.generic` when none), never the database text; the request is rolled back. A new unique constraint ships with its message (`make rules`).
- **Snapshots**: orders never depend on the current state of products or discount rules.
