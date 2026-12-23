# Products (Produits)

A **product** is a real item sold at events: sticker, print, T-shirt, original artwork…

| Field | Meaning |
|---|---|
| `reference` | Unique business code, **suggested** with the workspace's product format ([references.md](references.md), category code + first three letters of the name by default: `PRI-FOR`, `-2` suffix if taken); the user may type another one at creation and **change it later** |
| `category` | **Required** category (Print, Sticker, T-shirt…) |
| `name` | Specific name; the product is **displayed as « {category} {name} »** (category Print + name « Forêt » = « Print Forêt »), or « {name} » when its category does not prefix names |
| `sellingPrice` | Default price charged to customers (cents) |
| `buyingPrice` | **Last purchase price**, read-only: set only by restocking or receiving a supplier order (see [stock.md](stock.md)); a new product starts at **0 = never bought** (cost unknown) |
| `lowStockThreshold` | « Alerte stock bas », default 10; owned by Stock (`ProductStockSetting`, K9 in [stock.md](stock.md)), read and written through the product's API with the same field |
| `variants` | What is sold: **formats** of its category, typed **variantes**, or combinations of both (P27). Empty list = **unique product** |

Model: `src/Product/Domain/Product.php` (Doctrine entity; every price operation goes through `Product::prices()`, a `ProductPrices` over its history and channel prices), `Category.php`, `CategoryCode.php`; `SellableItem.php` and `VariantLabel.php` live in `src/Shared/Domain/`.

## Categories

A managed list (`Category`: `name` and short `code` unique within the workspace such as `PRI`, a `color`, an ordered list of **formats** (stored as `variants`) such as A5 / A4 / A3, and « préfixer le nom des produits » (`prefixesNames`, on by default)).
Every product has a category. Imports without category and free amounts use a category « Divers » (not prefixing names, so « Aquarelle » stays « Aquarelle »; created when missing, named after the user's language). The code prefixes the references suggested for its products; it is **suggested** from the first three letters of the name (made unique `PRI2`…), and the user may type another one at creation and change it later (existing product references do not change).
Categories are managed from `/products` (header button « Catégories »: list, « Ajouter une catégorie », edit name, code, colour, variants and name prefix; each row shows « Modifier », « Archiver » and « Supprimer » as buttons named after the category, « Désarchiver » and « Supprimer » for an archived one; on a phone the code and every variant go under the name, so the buttons stay on screen), created **inline from the product form** (« Nouvelle catégorie » button next to the category select, suggested code) or by an import (suggested code). Renaming a category renames how its products are displayed; past orders keep their snapshot.

The colour marks the category everywhere it is shown (product list and filters, dashboard best sellers, event order recap). It is picked from a palette of 12 colours, or chosen freely (« Couleur personnalisée »: colour area, hue slider, hex code); a custom colour used by a category is offered in the palette of every category of the workspace. A category created without a colour (import) takes the next palette colour.

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| P1 | Reference (R10 in [references.md](references.md)) and name are required (trimmed) | `Reference::of()`, `Product::rename()` | `ProductTest` |
| P2 | The suggested reference follows the workspace's product format (R2 in [references.md](references.md)), by default `{TYPE CODE or PRD}-{first 3 letters/digits of the name}` (accents removed, `X` when none), suffixed `-2`, `-3`… when taken. The product form fills it in while the name/type are typed, until the user types their own; a blank reference at creation takes the suggestion (imports and designs always do). A chosen reference (creation or edit, max 64 chars) must be unique in the workspace; renaming or re-typing a product never changes it | `ProductReferenceGenerator`, `ReferenceFormat::issue()`, `Product::changeReference()`, `ReferenceAvailability`, `CreateProductHandler`, `UpdateProductHandler` (+ DB unique index on workspace + reference) | `ReferenceFormatTest`, `ProductTest`, `ProductUseCasesTest`, `ProductApiTest` |
| P3 | Prices are never negative. Only the selling price is entered by the user; the buying price starts at 0 and changes only through purchases (`Product::bought()`: restock, supplier order reception, or copied when a variant moves to a new product). Editing a product never changes it | `Product::reprice()`, `Product::bought()` | `ProductTest`, `ProductUseCasesTest` |
| P4 | Variants are non-empty and unique per product; replacing the list is all-or-nothing | `Product::addVariant()`, `replaceVariants()` | `ProductTest` |
| P6 | A product is displayed (lists, pickers, order lines, reports) as `displayName()` = « {category} {name} », or its name when its category does not prefix names. Order lines snapshot that display name | `Product::displayName()`, `Product::sellable()` | `CategoryTest` |
| P7 | Within a workspace, category names are unique (case-insensitive) and category codes are unique, 1–8 letters/digits (stored uppercase). The suggested code is the first three letters/digits of the name (`TYP` when none), suffixed `2`, `3`… when taken; a blank code at creation takes the suggestion | `CategoryAvailability`, `CategoryCodeGenerator`, `CategoryCode::of()` (trims, uppercases, refuses anything but 1–8 letters/digits), `Category::recode()` | `CategoryCodeTest`, `CategoryTest`, `CategoryUseCasesTest`, `CategoryApiTest` |
| P19 | A category colour is a `#rrggbb` hex colour (stored lowercase). Without one, a new category takes palette colour n° (number of categories) | `Category::recolor()`, `CreateCategoryHandler` | `CategoryTest`, `CategoryUseCasesTest` |
| P20 | A category's formats are non-empty, unique (case-insensitive) and hold no ` · `. A format or rendition only has formats of its category. In the app, formats are **picked from the category's list**; new ones are created in « Catégories » only. A **variante** is typed on the product and is **not** added to the category's list (no new column: a label outside the list is a variante). Imports still add an unknown label to the category (nobody can pick during an import), except a combination: it goes to the product only, and one whose format the category does not have is written with « - » instead of « · ». Re-typing a product in a batch edit adds its formats to the new category. Labels are compared case-insensitively everywhere | `Category::offerVariant()`, `spellSold()`, `OfferedVariants`, `MoveVariantHandler`, `Format::describe()`, `Rendition::adjust()`, `VariantLabel` | `CategoryTest`, `OfferedVariantsTest` |
| P21 | Editing a category's variants (add, remove, reorder) cannot remove a format still used by a product of the category (alone or inside a combination), a format, a rendition not yet produced or a discount condition | `UpdateCategoryHandler`, `VariantUsage`, `VariantInUse` | `CategoryUseCasesTest` |
| P22 | **Renaming a format** renames it everywhere, inside combinations too (an empty label, or one another variant of the same product, format or rendition already has, is refused, ignoring case): the category, its products, formats, renditions, discount conditions, stock, orders (past ones included, with the units covered by their rule discounts, O20, and their supplies), supplier orders, stock checks and linked service items | `RenameCategoryVariantHandler`, `VariantRelabelling` | `CategoryVariantsTest` |
| P23 | When its category has formats, a product created or edited in the app (form or batch edit) has **at least one of them**, alone or combined: the product form picks the category's first format and never lets the last one be unticked; changing the category drops the formats the new category does not offer. Imports and variant moves are not held to it | `Product::assertVariantChosen()`, `CreateProductHandler`, `UpdateProductHandler`, `BatchUpdateProductsHandler` | `ProductTest`, `BatchUpdateProductsTest` |
| P27 | A product with formats and variantes is sold in every combination « <format> · <variante> », formats first in the category's order; one that is not made can be unticked (product form). A combination is **one label**: stock, orders, supplier orders, stock checks and service links keep one string. `VariantLabel` alone composes and splits it; a new label holding ` · ` is refused. Batch edit adds or removes a format or a variante and applies it to the combinations. Giving a first variante to a product that has formats only, or no variant (or a first format to one that has variantes only), **moves what it holds and sold** to the new label (15x15 → « 15x15 · vert »), everywhere P22 renames except design renditions; discount conditions on a format already cover it. The price stays one per product | `VariantLabel`, `VariantCombinations`, `FirstVariantMove`, `VariantRelabelling` | `VariantCombinationsTest`, `VariantCombinationsUseCasesTest` |
| P5 | **What is sold is a (product ULID, variant) tuple.** A product with variants requires one of *its* variants; a unique product accepts no variant | `Product::sellable(?variant)` → `SellableItem` | `ProductTest` |

`SellableItem` is the only way to obtain a sellable tuple, so an order line can never reference an invalid product/variant pair. It also carries the selling and buying prices at the time of sale: orders **snapshot** them, so later price changes never alter past orders.

## Filters & batch edit

The product list can be filtered by category (chips) and text. When a category is chosen, its formats and its products' variantes are offered as a « Variante » filter: picking some keeps the products having one of them, alone or inside a combination, and the stock column then shows **only the stock of the matching labels**. Ticked products (« Tout sélectionner » ticks or unticks what is visible only; search, filters and page keep the ticked products, the floating selection bar says « dont N masqués par les filtres » and the deletion confirmation names them, batch edit and deletion act on every ticked product, hidden ones included)
can be edited together: selling price (optionally **starting on a past day**: the price is then recorded in the history at that day, P18, and becomes current only when no later entry exists; today or empty = from now), the price on one sales channel (fixed, or from another channel ± € / % — see [channels.md](channels.md) C7), « Alerte stock bas » (empty keeps each product's threshold), category, formats to add (one every selected product already has is not offered), variantes to add (typed), formats and variantes to remove (P27). The batch form opens without focusing a field, so a tablet does not pop its keyboard up when only the category or variants change.

| # | Rule | Where | Tests |
|---|---|---|---|
| P8 | A batch edit goes through the same entity methods as a single edit; any violation (e.g. negative price) aborts the whole batch | `BatchUpdateProductsHandler` | `BatchUpdateProductsTest` |

## Archiving and deleting categories

Products, categories and a category's variants are **archived** when they are no longer made, to keep their history (orders, stock, reports) while decluttering the app.

| # | Rule | Where | Tests |
|---|---|---|---|
| P24 | An archived product, or any product of an archived category, is hidden from the catalogue (« N archivés » toggle on `/products` shows them) and from what is picked to enter something (order lines, supplier orders, discount conditions, variant moves). It keeps its stock, sales and reports; imports still match it. Restoring brings it back; a product archived by its category comes back with the category | `Product::archive()`, `restore()`, `isArchived()`, `Category::archive()` | `ProductTest`, `CategoryTest`, `ArchiveApiTest` |
| P25 | A category's formats can be archived (« Catégories » › edit, archive icon per variant): they, and the combinations holding them, stay on the products having them but are no longer offered by the pickers (product, format, rendition, batch, order and supplier order forms, discount conditions, variant moves). Renaming a variant keeps it archived; removing it forgets it | `Category::archiveVariants()`, `activeVariants()`, `Product::activeVariants()` | `CategoryTest`, `ProductTest`, `ArchiveApiTest` |
| P26 | A category can be **deleted** only when no product (archived ones included) and no format uses it; its discount conditions are removed, unless one is the only condition of a discount (change or delete that discount first). Otherwise archive it | `DeleteCategoryHandler`, `CategoryStillUsed`, `DiscountRule::withdrawCategory()` | `DeleteCategoryTest`, `DiscountRuleTest`, `ArchiveApiTest` |

UI: `/products` row action archive / unarchive (Lucide `Archive` / `ArchiveRestore`); « Catégories »: archive or delete each category, archived categories listed apart with « Désarchiver ».

**Product picker** (`ProductPicker.vue`): every form that chooses one product of the catalogue and its variant — order lines (new order, « Répartir en plusieurs produits », the link of a service item), « Choisir le produit » of a line without product, supplier order lines, the target of a variant move, the product of a discount condition — uses the same picker: a searchable box (archived products are not offered, except the one already chosen; order lines also show the price), then the product's active variants as chips (none for a product without variants). The variant named by the place (a service item's variation, the variant a move suggests) is selected; where a variant is required (order lines, « Choisir le produit », supplier orders), a product with a single active variant has it selected and adding without a variant answers « Choisissez une variante pour « … » ». A discount condition adds a « Toutes les variantes » chip and a move an « Aucune (produit unique) » chip, selected when nothing else is.

## Moving a variant

A product split per variant (« Mug Lichen », « Mug Fougère ») can be gathered into one product with variants, and a variant can move to another product:

| # | Rule | Where | Tests |
|---|---|---|---|
| P10 | The moved part is one variant of the source, or the **whole source** when it has no variants. The target is an existing product (not the source) or a new product with the source's category and prices | `MoveVariantHandler` | `MoveVariantTest` |
| P11 | The target variant is created when missing; left empty, sales merge into a target without variants. A target without variants that already has sales cannot get its first variant (those sales would have none) | `MoveVariantHandler`, `SoldWithoutVariant` | `MoveVariantTest` |
| P12 | Every order line of the moved (product, variant) now sells the target: name and variant change, **prices stay** as sold. Exceptions, so that sales of a product an import created read like sales of the target: a line with an unknown cost (null) takes the target item's first purchase unit cost (else its buying price, see orders O19); a line of an order imported from a service whose line prices may be discounted (SumUp, imports I9) is raised to the target's price on the order's day when lower, the raise going into « Remise {service} » so the order total stays what was charged. Service items linked to it (see imports I11) now point to the target. A line merges into a line of the same order already selling the target at the same prices | `Order::moveSales()`, `OrderLine::reassign()`, `OrderLine::raiseTo()`, `MovedSales` | `OrderTest`, `MoveVariantTest` |
| P13 | A source left without anything to sell (whole product moved, or its last variant) is **deleted**; discount conditions on it target the product it went into instead (quantities added when that product already has a condition) | `MoveVariantHandler`, `DiscountRule::replaceProduct()` | `DiscountRuleTest`, `MoveVariantTest` |

UI: row action « Faire de … une variante » / « Déplacer une variante de … » on `/products`. For a whole product, the form suggests the name without its last word as the target and that word as the variant (« Mug Lichen » → « Mug » + Lichen). The moved variant and « Dans la variante » are chips (the target's variants and its category's, with « Aucune (produit unique) »); an existing target is chosen with the product picker, which offers no variant when neither the target nor its category has any.

## Deleting a product

| # | Rule | Where | Tests |
|---|---|---|---|
| P14 | A deleted product leaves the catalogue, and the discount conditions on it are removed. Past orders keep their lines (name and prices are snapshots); reports show them under « Sans catégorie » | `DeleteProductHandler`, `DiscountRule::withdrawProduct()` | `DeleteProductTest`, `DiscountRuleTest` |
| P15 | A product that is the **only condition** of a discount cannot be deleted: change or delete that discount first | `OnlyEligibleProduct` | `DeleteProductTest`, `DiscountRuleTest` |

| P27 | Products ticked in the list (selection bar, « Supprimer la sélection ») are deleted together after confirmation, each like P14; one refused by P15 or of another workspace aborts the whole deletion | `DeleteProductsHandler`, `ProductDeletion` | `DeleteProductsTest`, `ProductApiTest`, e2e `products.spec.js` |
| P17 | Every selling price a product has had is kept with its date (creation, then each change; setting the same price records nothing). Products that existed before the history start with their current price at their creation date | `Product::prices()` → `ProductPrices::reprice()`, `SellingPriceChange` | `ProductTest`, `GetProductTest` |
| P18 | The price history can be corrected: add a past price with its day, change an entry's price or day, delete an entry (never the last one). Days are Europe/Paris, never in the future. The **selling price is always the entry with the latest day** (two entries on the same instant: the one recorded last, by id), so correcting the current entry fixes the price without adding a line. Past orders keep their own price snapshots | `ProductPrices::record()`, `amend()`, `forget()` (through `Product::prices()`) | `ProductTest`, `SellingPriceApiTest` |
| P28 | A product is an **article** (sold, priced) or a **supply** (« Fourniture »: packaging, flyers…), chosen at creation. A supply is stocked, bought, restocked and counted like an article but has no price (0, no channel price, no price history change) and is never sold: it is left out of order entry, discount rules, channel prices, catalogue export and the matching of imported sales — see [supplies.md](supplies.md) | `Product::supply()`, `isSupply()`, `SupplyIsNotSold`, `ProductRepository::articles()` | `SupplyTest`, `ProductApiTest` |

UI: trash icon on each row of `/products`, with a confirmation.

## Use cases & API

| Use case | Endpoint |
|---|---|
| `CreateProduct` | `POST /api/products` `{kind?: article\|supply, categoryId, name, reference?, sellingPrice, variants[], lowStockThreshold?}` (blank reference = suggestion) |
| `UpdateProduct` | `PUT /api/products/{id}` (same body; no reference = unchanged) |
| `SuggestProductReference` | `GET /api/products/reference-suggestion?name=&categoryId=` → `{reference}` |
| `BatchUpdateProducts` | `POST /api/products/batch` `{productIds[], sellingPrice?, priceSince? (YYYY-MM-DD), lowStockThreshold?, channelPrice?, changeCategory, categoryId?, addVariants[], removeVariants[]}` → `{updated}` |
| `GetProduct` | `GET /api/products/{id}` → product figures, all-time units sold, movements (purchases, supplier receptions, returns, inventory surplus, sales, inventory losses; newest first), selling price history, design |
| `RecordSellingPrice`, `AmendSellingPrice`, `ForgetSellingPrice` | `POST /api/products/{id}/prices`, `PUT` / `DELETE /api/products/{id}/prices/{changeId}` `{price, since: YYYY-MM-DD}` |
| `DesignProduct` | `POST /api/products/{id}/design` `{formatId, collectionId?}` → `{designId}` (see [designs.md](designs.md) D8) |
| `AttachProductToDesign` | `POST /api/products/{id}/attach-design` `{formatId, designId}` → `{designId}` (see [designs.md](designs.md) D8) |
| `MoveVariant` | `POST /api/products/{id}/move-variant` `{variant?, targetProductId? \| newProductName?, targetVariant?}` → `{targetProductId}` |
| `DeleteProduct` | `DELETE /api/products/{id}` → 204 |
| `ArchiveProduct` / `RestoreProduct` | `PUT` / `DELETE /api/products/{id}/archive` → 204 |
| `ArchiveCategory` / `RestoreCategory` / `DeleteCategory` | `PUT` / `DELETE /api/categories/{id}/archive`, `DELETE /api/categories/{id}` → 204 |
| `DeleteProducts` | `POST /api/products/deletion` `{productIds[]}` → `{deleted}` |
| `ListProducts` | `GET /api/products` (sorted by category then name; includes `displayName`, `categoryId`, `categoryName`, `activeVariants`, `archived`, `archivedItself`) |
| `CreateCategory` / `UpdateCategory` / `ListCategories` | `POST` `{name, color?, code?, variants?, prefixesNames?}` / `PUT /{id}` `{name, color, code?, variants?, prefixesNames?, archivedVariants?}` / `GET /api/categories` → `{id, name, code, color, variants, prefixesNames, archivedVariants, archived}` |
| `RenameTypeVariant` | `POST /api/categories/{id}/variant-renaming` `{from, to}` |
| `SuggestCategoryCode` | `GET /api/categories/code-suggestion?name=` → `{code}` |

`ListProducts` also returns each product's sales of the **current year** (Europe/Paris): `salesYear`, `unitsSold` and `sales` (line totals after their share of the discounts (O20), every variant together, see [dashboard](dashboard.md) B7).

UI: `/products` (`ProductsPage.vue`) — filters, list with selection (Maj + clic on a box ticks or unticks every product between it and the box clicked before, in the list's sort order), create/edit and batch edit in modals. The list is sortable and shows each product's category (with its colour mark), its collection (shown whole, on two lines when it does not fit; blank without one; the toolbar's Collection filter lists the collections of the products shown, plus « Sans collection », and is hidden when none has a collection), its variants (blank for a single product), stock, cost (stock cost, see K10), its price on the main channel alone (the other channels' prices are read on the product page, in the form and in the batch edit) and the year's sales last (articles only, blank when zero); margin is read on the product page and in the product report.
Products never bought (buying price 0) show a warning icon (Lucide `TriangleAlert`) to remind that the margin is overstated, and no margin. A « N produits sans coût d'achat » toggle keeps only those products (`/products?purchase-price=missing`, linked from the dashboard warning).

**Product page** `/products/{id}` (`ProductDetailPage.vue`, product names in the list link to it): key figures (reference, category, variants, selling price, stock cost, margin, stock with badge, units sold this year and ever), « Stock » (lots per variant, oldest sold first), « Mouvements » (paginated timeline, links to the order, supplier order or event), « Prix de vente » (history, current price first with the change from the previous one; each entry can be edited or deleted, « Ajouter un prix passé ») and « Design » (link to its design, or « Créer son design » / « Rattacher à un design »). Header: « Modifier », « Réapprovisionner ».
