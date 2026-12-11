# MossyTrunk app map

Where each thing you can see or click in MossyTrunk lives in the code. MossyTrunk is the back office of a small craft business: events (markets and fairs), orders, products and stock, supplier orders, designs, planning, product reports, accounting (URSSAF) and connected sales services (SumUp, Etsy, the studio website). Read this map when someone names a part of the UI ("the card on the dashboard", "the red button on an order"), then open only the file in that row.

**Any change to the UI updates this file in the same commit** (rule in [CLAUDE.md](CLAUDE.md)).

## How to read it

- Paths are relative to `assets/vue/`, unless they start with `src/`, `templates/`, `translations/`, `e2e/` or `assets/` (then they are from the repo root).
- Words in **bold** are what is on screen, in English, copied from `i18n/en/*.json`. The French text is in `i18n/fr/` with the same keys.
- `t:orders.page.new` is the translation key the code passes to `t()`. The namespace is the file name in `i18n/en/` (the key `orders.page.new` is in `orders.json` under `page`, `new`). Grep the key in the file named in the same row to land on the exact line.
- `name` in backticks (function, ref, prop, CSS class) is greppable in the file of the same row.
- Pages are one Vue file each, in `pages/`. The component folder has the name of the area: `pages/OrdersPage.vue` uses `components/orders/`.
- Short words used in the tables: a "row action" is an icon-only button in the last cell of a table row (`components/ui/IconButton.vue`); "Delete" buttons ask a confirmation first (`components/ui/ConfirmButton.vue`).
- Not in the map? Grep the English words in `i18n/en/`, then the key in `pages/` and `components/`. From a French label, grep it in `i18n/fr/` first to get the key.

## Contents

1. [Words for things](#words-for-things)
2. [The frame](#the-frame): layout, sidebar, toasts, dialogs
3. [Dashboard](#dashboard)
4. [Orders](#orders)
5. [Markets and fairs (events)](#markets-and-fairs-events)
6. [Discounts](#discounts)
7. [Sales channels](#sales-channels)
8. [Designs](#designs)
9. [Planning](#planning)
10. [Products](#products)
11. [Supplier orders](#supplier-orders)
12. [Product report](#product-report)
13. [Accounting](#accounting)
14. [Settings](#settings)
15. [Sign-in and server-rendered pages](#sign-in-and-server-rendered-pages)
16. [Shared building blocks](#shared-building-blocks)
17. [Outside the window](#outside-the-window)
18. [From a button to the backend](#from-a-button-to-the-backend)

## Words for things

| You may say | It is | Start at |
| --- | --- | --- |
| home, overview, main screen | Dashboard (`/dashboard`; `/` redirects there) | `pages/DashboardPage.vue` |
| market, fair, show, convention, event | Event, **Markets & fairs** | `pages/EventsPage.vue`, `pages/EventDetailPage.vue` |
| sale, ticket, receipt | Order | `pages/OrdersPage.vue`, `pages/OrderDetailPage.vue` |
| order check, tick the orders, notebook check | Order check of an event | `pages/OrderCheckPage.vue` |
| inventory, count, stock take | Stock check of an event | `pages/StockCheckPage.vue` |
| item, article, SKU | Product (kind article); a supply is a product of kind supply | `pages/ProductsPage.vue` |
| supplies, packaging, sleeves, envelopes | Supplies (kind supply, tracked in stock, never sold) | `pages/ProductsPage.vue` (toggle **Supplies**), `components/channels/ChannelSupplies.vue` |
| type, category, Print, Sticker | Product type (with color and variants) | `components/products/ProductTypesModal.vue` |
| variant, size, option | Variant of a type or product | `components/products/VariantPicker.vue`, `components/products/TypeVariantsEditor.vue` |
| price, selling price | Main channel price; other channels have their own | `components/channels/ChannelPrices.vue`, `components/products/PriceHistory.vue` |
| lot, FIFO, stock history | Stock lots of a product | `components/products/StockHistory.vue`, `components/stock/LotStrip.vue` |
| restock, reorder, replenish | Restock: add to stock (product) or planned order to a supplier (planning) | `components/products/RestockForm.vue`, `components/planning/RestockForm.vue` |
| purchase, supplier order, PO | Supplier order | `pages/SupplierOrdersPage.vue`, `pages/SupplierOrderDetailPage.vue` |
| unpack, receive, delivery | Reception of a supplier order, **Unpack the parcel** | `components/purchasing/SupplierOrderReception.vue` |
| design, artwork | Design (declined onto templates) | `pages/DesignsPage.vue`, `pages/DesignDetailPage.vue` |
| template, gabarit, format | Template (`gabarit` in code) | `components/designs/GabaritManager.vue` |
| collection | Collection of designs | `components/designs/CollectionForm.vue`, `components/designs/DesignIndex.vue` |
| workbench, bench, in progress | Designs **On the workbench** | `components/designs/WorkbenchCard.vue` |
| adaptation, declination, adjustments | Declination of a design onto a template | `components/designs/DeclinationCard.vue` |
| release, launch steps | Release plan (dated backward steps) | `components/planning/ReleaseTimeline.vue`, `components/planning/ReleaseForm.vue` |
| channel, shop, market stall, Etsy shop | Sales channel | `pages/ChannelsPage.vue`, `pages/ChannelDetailPage.vue` |
| fee, tax, cost per order | Channel cost | `components/channels/ChannelCosts.vue` |
| service, import, connection, SumUp, Etsy, website | Connected service | `components/settings/ConnectedServices.vue`, `components/settings/ServiceModal.vue` |
| items to link, unlinked items | External items of a service | `components/import/ExternalItemLinker.vue` |
| reference, number format, SKU format | Reference format | `components/settings/ReferenceFormats.vue` |
| discount, promo, offer | Discount rule (automatic or manual) | `pages/DiscountsPage.vue` |
| URSSAF, declaration, contributions | Accounting | `pages/AccountingPage.vue`, `components/accounting/DeclarationSlip.vue` |
| best sellers, palmares, ABC, matrix, verdict | Product report | `pages/ProductReportsPage.vue`, `components/reports/` |
| to do, agenda, late | Planning agenda | `pages/PlanningPage.vue`, `components/planning/AgendaBlock.vue` |
| toast, notification | Toast | `components/ui/ToastHost.vue`, `composables/useToast.js` |
| popup, dialog, modal, drawer | Modal (`variant="drawer"` slides in for order entry) | `components/ui/BaseModal.vue` |
| table, list | Data table with pagination | `components/ui/DataTable.vue` |

## The frame

Routes: there is no router in the browser. Each page has its own route in Symfony, one controller per page in `src/Presentation/Web/Page/<Name>PageController.php` (it names the Vue page, the title key in `translations/pages+intl-icu.en.yaml` and the API URLs preloaded for it). `templates/page.html.twig` mounts the page, `templates/base.html.twig` is the HTML shell. Navigation between pages goes through Turbo Drive; code navigates with `visit()` in `composables/useNavigation.js`. Navigation entries are in the `groups` array of `layouts/AppLayout.vue`, labels in `i18n/en/layout.json`.

### Layout: `layouts/AppLayout.vue`

Used by every page except the sign-in error page. The page passes its `title` and fills the slots `back`, `actions` and the default slot.

| On screen | File and anchor |
| --- | --- |
| **mossytrunk** logo at the top left, link to `/` | `layouts/AppLayout.vue` `app-layout__brand` |
| Left menu (a top strip that scrolls sideways on a phone), **Main navigation** | `layouts/AppLayout.vue` `groups`, `t:layout.nav.label` |
| Entries: **Dashboard**; group **Sales**: **Orders**, **Markets & fairs**, **Discounts**, **Sales channels**; group **Workshop**: **Designs**, **Planning**, **Products**, **Suppliers**; group **Office**: **Product report**, **Accounting**; at the bottom **Settings** | `layouts/AppLayout.vue` `groups` (the **Suppliers** entry goes to `/supplier-orders`, the **Product report** entry to `/reports/products`) |
| Active entry highlighted | `isActive` in `layouts/AppLayout.vue` |
| Workspace name, e-mail, **Sign out** button | `layouts/AppLayout.vue` `app-layout__account`, `t:layout.signOut`; data from `composables/useSession.js`; posts to `/logout` |
| Language select | `components/ui/LanguageSelect.vue`, `composables/useLanguage.js` |
| Page title and, under it, the back link | `layouts/AppLayout.vue` `app-layout__title`, `components/ui/BackLink.vue` |
| Buttons at the right of the title | slot `actions`, filled by each page |
| Toasts | `components/ui/ToastHost.vue` (queue in `composables/useToast.js`) |
| Tooltips of icon buttons | `TooltipProvider` in `layouts/AppLayout.vue` |

`layouts/AuthLayout.vue`: centered card with the **mossytrunk** brand, used by `pages/LoginPage.vue` only.

Theme colors are set on `<html>` by `templates/base.html.twig` from the user's theme and read by `composables/useTheme.js`. Styles: `assets/styles/tokens.css`, `assets/styles/base.css`, `assets/styles/modal.css`. Top loading bar: `assets/progress-bar.js`.

## Dashboard

Route `/dashboard`, page `pages/DashboardPage.vue`, data `composables/useDashboard.js`, API `/api/dashboard`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| Year select at the top right (**Year**) | `pages/DashboardPage.vue` `yearOptions`, `t:dashboard.year` | `useDashboard` `load` |
| Card **Planning** with the late and this-week tasks, link **See the planning** | `pages/DashboardPage.vue` `dueItems`, rows `components/planning/AgendaRow.vue` | `composables/usePlanning.js` `tickItem` |
| Welcome block **No sales yet**, button **Create an event** (goes to `/events?new`) | `pages/DashboardPage.vue` `dashboard-welcome`, `t:dashboard.welcome.title` | shown when `isEmpty` |
| Warning line about products never bought, link **See products without a buying cost** | `pages/DashboardPage.vue` `dashboard-page__check`, `t:dashboard.checks.seeWithoutCost` | goes to `/products?purchase-price=missing` |
| Warning line about negative or low stock, link **See products to restock** | `pages/DashboardPage.vue`, `t:dashboard.checks.seeLowOnStock` | goes to `/products?stock=low` |
| Receipt-style card **{year} result** (turnover, buying cost, expenses, URSSAF, result) | `components/reporting/ResultReceipt.vue`; lines built by `composables/useResultLines.js`, `t:dashboard.receipt.title` | |
| Card **Result by month**, bar chart with hover tooltip | `components/dashboard/MonthlyResultChart.vue` | |
| Card **Markets & fairs of the year**, bars per event, each links to the event | `components/reporting/ResultBars.vue` (track `components/reporting/KeptShareTrack.vue`), `t:dashboard.events.title` | |
| Card **Best sellers** with **Products** and **Types** lists | `components/dashboard/BestSellers.vue`, `t:dashboard.bestSellers.title` | colors from `composables/useTypeColor.js` |
| Card **Monthly breakdown** table, button **Show all {count} months** / **Hide months without activity** | `components/dashboard/ResultsTable.vue`, `t:dashboard.monthlyDetail` | |
| Card **Year comparison** (only with more than one year) | `components/dashboard/ResultsTable.vue`, `t:dashboard.yearComparison` | |

## Orders

Route `/orders`, page `pages/OrdersPage.vue`, data `composables/useOrders.js`, `composables/useOrderSearch.js`, API `/api/orders`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **Import sales** button (one per ready connected service) | `pages/OrdersPage.vue` `sync`, `t:orders.page.sync` | `composables/useImport.js` |
| **Fill in buying costs** button (when some orders lack a cost) | `pages/OrdersPage.vue` `onFillCosts`, `t:orders.page.fillCosts` | `fillMissingCosts` in `useOrders.js` |
| **New order** button, opens the drawer **New order** | `pages/OrdersPage.vue` `formOpen`, `t:orders.page.new` | `components/orders/OrderForm.vue`; `place` in `useOrders.js`; draft kept by `composables/useOrderDraft.js` |
| Message about dates without an event, link **Create an event** | `components/import/ImportProblem.vue` | |
| Notice **{count} {service} item to link to your products.** and button **Link items** | `components/import/ExternalItemsNotice.vue` | goes to `/settings` |
| **Event** filter | `components/orders/EventFilter.vue` | |
| Search box (**Order number, date, time…**), channel select, link about orders with an item without a product | `components/orders/OrderFilters.vue` | |
| The orders table, grouped by day, with checkboxes | `components/orders/OrderList.vue`; columns **Reference**, **Time**, **Items**, **Discounts**, **Total**, **Real profit**, **Payment**, **Source** | payment icon `components/orders/PaymentMethod.vue` |
| Badges **Refunded**, **Cancelled**; warning icons for an item to link or an unknown buying cost | `components/orders/OrderList.vue` `t:orders.list.refunded` | |
| Bar that appears when rows are checked: **Recompute channel costs**, **Add a supply**, **Delete selection** | `pages/OrdersPage.vue`, bar `components/ui/SelectionBar.vue`; `t:orders.selection.count` | `recomputeCharges`, `addSupplies`, `removeSelected` in `useOrders.js` |
| Dialog **Add a supply** (on the checked orders) | `components/orders/SupplyForm.vue` | |

New-order form (`components/orders/OrderForm.vue`): **Date**, **Sales channel**, **Event** (**Choose an event**), the list of items (`components/orders/OrderDraftLines.vue`, adder `components/orders/OrderLinePicker.vue` with product picker `components/products/ProductPicker.vue`), **Manual discounts**, **Comment**, running totals (`components/orders/OrderTotals.vue`), button **Save order**. The price preview calls `/api/orders/preview` (`composables/useOrderDraft.js`).

### Order detail

Route `/orders/{id}`, page `pages/OrderDetailPage.vue`, API `/api/orders/{id}`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| Back link **Orders** | `pages/OrderDetailPage.vue` `t:orders.detail.back` | `listUrl` keeps the list filters |
| **Merge with…** button, dialog **Merge two orders** | `components/orders/MergeOrderForm.vue` | `mergeWith` in `useOrders.js` (`/api/orders/{id}/merge`) |
| **Refund** button (then **Confirm refund**) | `pages/OrderDetailPage.vue` `t:orders.detail.refund` | `refund` (`/api/orders/{id}/refund`, `src/Presentation/Api/Order/RefundOrderController.php`) |
| **Delete order** button (then **Confirm deletion**) | `pages/OrderDetailPage.vue` `t:orders.detail.delete` | `remove` |
| Badge for a refunded or cancelled order, event link, channel, source, payment method | `pages/OrderDetailPage.vue` | |
| Card **Items**: lines table (**Product**, **Qty**, **Unit price**, **Total**), icons **Choose the product** and **Split into several products** | `components/orders/OrderLines.vue` | |
| Dialog **Choose the product** | `components/orders/IdentifyLineForm.vue` | `identifyLine` in `composables/useOrders.js` |
| Dialog **Split into several products** | `components/orders/SplitLineForm.vue` | `splitLine` in `composables/useOrders.js` |
| Card **Comment**, pencil, dialog | `components/orders/NoteForm.vue` | `annotate` in `composables/useOrders.js` |
| Card **Amount**: **Subtotal**, discounts, **Shipping**, **Total**; button **Add a discount** | `components/orders/OrderTotals.vue`; dialog `components/orders/GrantDiscountForm.vue` | `grantDiscount` in `composables/useOrders.js` |
| Card **Supplies**: list, button **Add a supply** | `components/orders/OrderSupplies.vue`, `components/orders/SupplyForm.vue` | |
| Card **Margin**: **Collected**, **Buying cost**, **Gross margin**, pencil on postage, dialog **Postage** | `components/orders/OrderMargin.vue`, `components/orders/PostageForm.vue` | `stamp` in `composables/useOrders.js` |

### Order check

Route `/events/{id}/check`, page `pages/OrderCheckPage.vue` (button **Check the orders** on an event). Back link to the event, button **Go to the stock check**, switch **Only orders left to check**, progress bar **Orders checked**, one row per order `components/orders/OrderToCheck.vue` with its checkbox (`composables/useOrderCheck.js`), buttons **Stop for now**, **Back to the event**.

## Markets and fairs (events)

Route `/events`, page `pages/EventsPage.vue`, data `composables/useEvents.js`, API `/api/events`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **New market or fair** button and dialog | `pages/EventsPage.vue` `t:events.page.new`, form `components/events/EventForm.vue` | `create` in `useEvents.js` |
| Card **Upcoming**: list with "in N days" or **Ongoing**, **Committed expenses**, **Result** | `components/events/EventList.vue` | |
| Card **Past**: sortable comparison table (Event, Date, Days, turnover, expenses, result, share kept, per day), icon for a likely missing order | `components/events/EventComparison.vue`, header `components/ui/SortableHeader.vue`, bar `components/reporting/KeptShareTrack.vue` | |

Event form fields: **Name**, **Location**, **Dates** (range picker), **Preparation** (`components/planning/ReadyMarginField.vue`, days of margin before the event).

### Event detail

Route `/events/{id}`, page `pages/EventDetailPage.vue`, API `/api/events/{id}` plus `/report`, `/target`, `/preparation`, `/stock-checks`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| Header with location and dates | `components/events/EventHeader.vue` | |
| Buttons **Edit**, **Check the orders**, **Do a stock check**, **Add a donation**, **Add an expense** | `pages/EventDetailPage.vue` `t:events.detail.addExpense` | the two links go to `/events/{id}/check` and `/events/{id}/stock-check` |
| Stock differences found by a stock check, with a dismiss button | `components/stock/StockDiscrepancies.vue` | |
| Card **Preparation**: **Ready on {day}**, **Releases**, **Restocks**, button **Prepare a restock** | `components/planning/EventPreparation.vue`; rows `components/planning/ReleaseTimeline.vue`, `components/planning/RestockRow.vue` | dialog `components/planning/RestockForm.vue` |
| Report: receipt **Result**, **Gross sales**, **Discounts given**, **Sales target**, link **See orders** (to `/orders?event=...`) | `components/events/EventReport.vue`, `components/events/SalesTarget.vue`, `components/reporting/ResultReceipt.vue` | `/api/events/{id}/report` and `/target` |
| Sold items by type, checkbox **Show item details** | `components/events/OrderRecap.vue`, `components/ui/TypeMark.vue` | |
| **Expenses** table, pencil and trash per row | `components/events/ExpenseList.vue`; form `components/events/ExpenseForm.vue` (switch **Share over several events**) | |
| **Donations** table | `components/events/DonationList.vue`; form `components/events/DonationForm.vue` | |

### Stock check

Route `/events/{id}/stock-check`, page `pages/StockCheckPage.vue` (button **Do a stock check**). Search box, switch **Only items sold at the event (and supplies)**, count table `components/stock/StockCountTable.vue`, button **Save stock check** (`t:stock.check.save`).

## Discounts

Route `/discounts`, page `pages/DiscountsPage.vue`, data `composables/useDiscountRules.js`, API `/api/discount-rules`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **New discount** button, dialog | `pages/DiscountsPage.vue` `t:discounts.page.new`, form `components/discounts/DiscountRuleForm.vue` | `useRulePrice.js` shows the customer price |
| Card **Running and upcoming**, card **Past** | `components/discounts/DiscountRuleList.vue` | |
| On a rule: switch to start or stop, pencil, trash, **Regular price**, **Customer saving** | `components/discounts/DiscountRuleList.vue` | `onToggle` in `pages/DiscountsPage.vue` |
| Form: switch **Manual discount**, **Conditions** (quantity × type or product, **or** alternatives, variants), **Action** (percent or amount off), **Period** | `components/discounts/DiscountRuleForm.vue` | `components/products/ProductPicker.vue`, `components/products/VariantChoice.vue` |

## Sales channels

Route `/channels`, page `pages/ChannelsPage.vue`, data `composables/useSalesChannels.js`, `composables/useChannelCosts.js`, `composables/useChannelPrices.js`, API `/api/sales-channels`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **Add a channel** button, dialog | `pages/ChannelsPage.vue` `t:channels.add`, form `components/channels/SalesChannelForm.vue` (**Name**, **Kind**, **Linked service**) | `components/settings/ServiceOptions.vue` for the kind cards |
| List of channels: name link, kind badge, **Main channel** badge, costs summary, pencil, trash | `components/channels/SalesChannels.vue` | |

### Channel detail

Route `/channels/{id}`, page `pages/ChannelDetailPage.vue`.

| On screen | File and anchor |
| --- | --- |
| **Delete {name}** (not on the main channel), **Edit** | `pages/ChannelDetailPage.vue`, form `components/channels/SalesChannelForm.vue` |
| Card **Costs per order**, button **Add a cost**, list with pencil and trash | `components/channels/ChannelCosts.vue`, form `components/channels/ChannelCostForm.vue` (percent or fixed) |
| Card **Supplies**: toggle chips of the supplies offered on this channel | `components/channels/ChannelSupplies.vue` |
| Card **Prices**: search box, table, pencil per product | `components/channels/ChannelPrices.vue`, form `components/channels/ChannelPriceForm.vue` (switch to follow the main price) |
| Button **Edit the shown prices** (batch change) | `components/channels/ChannelBatchPriceForm.vue`, fields `components/products/BatchChannelPrice.vue` |

## Designs

Route `/designs`, page `pages/DesignsPage.vue`, data `composables/useDesigns.js`, `composables/useDesignFilters.js`, API `/api/designs`, `/api/gabarits`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **Templates** button, dialog | `pages/DesignsPage.vue` `t:designs.page.gabarits`, `components/designs/GabaritManager.vue` | |
| **New collection** button, dialog | `components/designs/CollectionForm.vue` | |
| **New design** button, dialog | `components/designs/DesignForm.vue` | |
| Band **On the workbench** with a card per design (progress bar, **Ready to confirm**) | `components/designs/WorkbenchCard.vue` | |
| Left list **Collections** with **All designs** | `components/designs/DesignIndex.vue` | |
| Shelf title, switch **On the workbench** on a collection, status filter, design rows (**Set aside**, **Not adapted yet**) | `pages/DesignsPage.vue`, `components/designs/DesignRows.vue` | |
| Collection footer: **Edit**, **Add a design**, **Plan the release**, **Release the collection from the workshop** (then **Confirm**), delete collection | `pages/DesignsPage.vue`; release `components/planning/ReleaseForm.vue`, `components/planning/ReleaseTimeline.vue` | |

### Design detail

Route `/designs/{id}`, page `pages/DesignDetailPage.vue`.

| On screen | File and anchor |
| --- | --- |
| **Delete**, **Edit**, **Release from the workshop** / **Create the new products** | `pages/DesignDetailPage.vue` |
| Switch **On the workbench**, notes, release plan (read-only when inherited from the collection, button **Plan this design separately**) | `pages/DesignDetailPage.vue`, `components/planning/ReleaseTimeline.vue` |
| **Adapt to** buttons, one per template | `pages/DesignDetailPage.vue` `onDecline` |
| One card per template with its checklist of adjustments, **Save adaptation**, link **See product** | `components/designs/DeclinationCard.vue` |

## Planning

Route `/planning`, page `pages/PlanningPage.vue`, data `composables/usePlanning.js`, `composables/usePlanningTimeline.js`, `composables/usePlanningSettings.js`, API `/api/planning`. Business rules: `docs/business/`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **Prepare a restock** button, dialog | `pages/PlanningPage.vue`, `components/planning/RestockForm.vue` (**Supplier**, **Note**, **Event**, **Order lead time (days)**) | |
| Chips **Late · {n}** and **This week · {n}** | `components/planning/PlanningSummary.vue` | |
| Card **Overview**: week timeline | `components/planning/PlanningTimeline.vue` | |
| Card **To do** with blocks **Late**, **This week**, **Waiting**, **Later** | `components/planning/AgendaBlock.vue`, row `components/planning/AgendaRow.vue` (tick, **Place the order**, edit, delete) | `tickItem` in `composables/usePlanning.js` |
| Release steps editor (**Add a step**, days, per design, waiting) | `components/planning/StepListEditor.vue`, `components/planning/TargetPicker.vue` (**A date** / **An event**) | form `components/planning/ReleaseForm.vue` |

## Products

Route `/products`, page `pages/ProductsPage.vue`, data `composables/useProducts.js`, `composables/useProductFilters.js`, `composables/useProductTypes.js`, API `/api/products`, `/api/product-types`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **Export for {service}** buttons (CSV download) | `pages/ProductsPage.vue` `t:products.page.exportFor` | `/api/services/{key}/catalogue.csv` |
| **Product types** button, opens a dialog of types | `components/products/ProductTypesModal.vue`, list `components/products/ProductTypeList.vue`, form `components/products/ProductTypeForm.vue` (**Name**, **Color**, **Variants**, **Code and display**) | colors `components/products/TypeColorPicker.vue`, `components/products/TypeCustomColor.vue`; variants `components/products/TypeVariantsEditor.vue` |
| **New product** / **New supply** button | `pages/ProductsPage.vue` `t:products.page.new`, form `components/products/ProductForm.vue` (**Kind**, **Type**, **Name**, price, **Variants**, **Reference and stock**) | `components/products/TypeSelect.vue` creates a type on the fly, `components/products/VariantPicker.vue`, `components/products/VariantsInput.vue` |
| Filters: articles or supplies, search, type chips, low-stock, missing-cost and archived counters, variant filter | `components/products/ProductFilters.vue` | |
| Stock value line for the shown products | `components/stock/StockPotential.vue` | |
| Product table (**Name**, **Type**, **Collection**, **Stock**, **Cost**, **Margin**, **Sales {year}**) | `components/products/ProductList.vue`, `components/products/StockBadge.vue` | |
| Row actions: stock history, restock, edit, archive / unarchive, delete | `components/products/ProductList.vue` | restock `components/products/RestockForm.vue`; history `components/products/StockHistory.vue` with `components/stock/LotStrip.vue` |
| Bar when rows are checked: **Edit selection**, **Delete selection** | `pages/ProductsPage.vue`, form `components/products/ProductBatchForm.vue` | `batchUpdate` (`/api/products/batch`) |
| Dialog to make a product a variant of another | `components/products/MoveVariantForm.vue` | `moveVariant` in `composables/useProducts.js` |
| Small tag preview in the product form | `components/products/ProductTag.vue` | |

### Product detail

Route `/products/{id}`, page `pages/ProductDetailPage.vue`, API `/api/products/{id}`, `/api/products/{id}/stock`.

| On screen | File and anchor |
| --- | --- |
| Buttons **Edit**, **Restock** | `pages/ProductDetailPage.vue` |
| Facts: **Reference**, **Type**, **Variants**, price, per-channel price (pencil opens `components/channels/ChannelPriceForm.vue`), **Stock unit cost**, **Margin**, **In stock**, **Potential turnover**, **Sold** | `pages/ProductDetailPage.vue`, `components/ui/StatusBadge.vue` |
| Card **Stock**: lots, oldest to newest | `components/products/StockHistory.vue` |
| Card **Movements** | `components/products/ProductMovements.vue` |
| Card of the price: price changes over time, **Add a past price** | `components/products/PriceHistory.vue` |
| Card **Design**: **Create its design**, attach to a design, link to the design | `components/products/ProductDesign.vue` |

## Supplier orders

Route `/supplier-orders` (menu entry **Suppliers**), page `pages/SupplierOrdersPage.vue`, data `composables/usePurchasing.js`, API `/api/supplier-orders`, `/api/suppliers`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **Suppliers** button, dialog to add and edit suppliers (**Order lead time**) | `components/purchasing/SupplierManager.vue` | |
| **New order** button, drawer **New supplier order** | `components/purchasing/SupplierOrderForm.vue` (draft restored message **Start over**, **Ordered products**, **Discount and delivery**, currency, totals) | `components/purchasing/SupplierSelect.vue` (**New supplier…**), `components/purchasing/PurchaseLinePicker.vue` (**One product** / **A whole type**, **New product** opens `components/products/ProductForm.vue`) |
| Status filter | `pages/SupplierOrdersPage.vue` `t:purchasing.page.filterLabel` | |
| Orders table | `components/purchasing/SupplierOrderList.vue` | |

### Supplier order detail

Route `/supplier-orders/{id}`, page `pages/SupplierOrderDetailPage.vue`.

| On screen | File and anchor |
| --- | --- |
| **Delete**, **Merge**, **Edit**, **Unpack the parcel** | `pages/SupplierOrderDetailPage.vue` |
| Merge dialog **Merge with another order** | `components/purchasing/MergeSupplierOrderForm.vue` |
| Facts (**Supplier**, **Ordered on**, **Total paid**, **Exchange rate**, **Status**) and lines table (**Ordered**, **Received**, **Unit cost**, **planned**) | `pages/SupplierOrderDetailPage.vue`, gap badge `components/ui/QuantityGap.vue` |
| Unpacking, line by line: **Everything arrived ({count})**, **Received quantity**, **Review the unpacking**, **Confirm the unpacking** | `components/purchasing/SupplierOrderReception.vue` |

## Product report

Route `/reports/products`, page `pages/ProductReportsPage.vue`, data `composables/useProductReports.js`, `composables/useProductAnalysis.js`, API `/api/reports/products` and `/api/reports/products/analysis`. Labels in `i18n/en/reports*.json`.

| On screen | File and anchor |
| --- | --- |
| Period select (**Last 12 months**, **Since the start**, years), summary line | `pages/ProductReportsPage.vue` `t:reports.period.label` |
| View switch **Best sellers**, **Decisions**, **Concentration**, **Matrix**, **Stock**, **Events** | `pages/ProductReportsPage.vue` `t:reports.views.label` |
| **Best sellers** bars with tooltip (full price, discounts, cashed, margin) | `components/reports/ProductPalmares.vue`, `components/ui/ChartTip.vue` |
| **Decisions**: verdict tiles, sortable table (**Verdict**, **Class**, **Quadrant**, **Stock**, **Lasts**) | `components/reports/ProductDecisions.vue`, `components/reports/VerdictTiles.vue`, `components/reports/VerdictBadge.vue`, `components/reports/ClassChip.vue`, `components/reports/StockStateBadge.vue` |
| **Concentration**: cumulative margin curve and ABC classes | `components/reports/AbcConcentration.vue` |
| **Matrix**: pace against margin per unit, per type | `components/reports/QuadrantMatrix.vue`, `components/reports/QuadrantPanel.vue` |
| **Stock** view: cover in orders | `components/reports/StockCover.vue` |
| **Events** view: heat table product by event | `components/reports/EventHeat.vue`, `components/reports/EventStrip.vue` |
| Side sheet of a clicked product (**Why this verdict**, **Where it sold**, **Where the margin comes from**, link **Product page**) | `components/reports/ProductSheet.vue`, `components/reports/SheetChecks.vue`, `components/reports/SheetEvents.vue`, `components/reports/SheetReceipt.vue` |
| Closed box **How it is calculated** | `components/ui/FormDisclosure.vue` inside each view |

## Accounting

Route `/accounting`, page `pages/AccountingPage.vue`, data `composables/useAccounting.js`, API `/api/accounting/urssaf` (declare: `PUT /api/accounting/urssaf/{period}/declaration`, `src/Presentation/Api/Accounting/DeclarePeriodController.php`).

| On screen | File and anchor | Logic |
| --- | --- | --- |
| Switch **Every month** / **Every quarter** (**Declare to URSSAF**) | `pages/AccountingPage.vue` `onPeriodicity` | |
| Year select | `pages/AccountingPage.vue` `onYear` | |
| Section **URSSAF declarations**; line **{count} more period to declare:** with period buttons | `pages/AccountingPage.vue` `otherPending` | |
| Declaration slip of the chosen period: **Sales of goods (BIC)**, **Orders**, **Estimated contributions**, **Declare before**, status badge, buttons **Mark as declared** and **Withdraw the declaration** | `components/accounting/DeclarationSlip.vue` | `onDeclare`, `onWithdraw` in `pages/AccountingPage.vue` |
| Grid of the periods of the year | `components/accounting/PeriodLedger.vue` | |
| Card **Stock left to sell** | `components/stock/StockPotential.vue`; `/api/accounting/stock-potential`, `composables/useStockPotential.js` | |
| Card **Export orders**: period choice, button **Download the CSV** | `components/accounting/OrdersExport.vue` | `exportUrl` in `composables/useAccounting.js` (`src/Presentation/Api/Accounting/ExportOrdersController.php`) |

## Settings

Route `/settings`, page `pages/SettingsPage.vue`.

| On screen | File and anchor | Logic |
| --- | --- | --- |
| **Workspace** name and **Manage my mossyleaf account** link | `pages/SettingsPage.vue` `t:settings.manageAccount` | `composables/useSession.js` |
| Card **Connected services**, button **Add a service** | `pages/SettingsPage.vue` `t:settings.services.add` | `composables/useServices.js` |
| Dialog to pick and fill a service | `components/settings/ServiceModal.vue`, `components/settings/ServicePicker.vue` (**Already added**), `components/settings/ServiceForm.vue` (**Access**, **Import**, copy callback address) | |
| A service row: **Import sales**, **Items**, **Import catalogue**, **Write references to {label}**, **Publish the catalogue**, **Connect the shop**, **Disconnect**, pencil, trash | `components/settings/ConnectedServices.vue`; file upload `components/settings/CatalogueImportButton.vue` | `src/Presentation/Api/Integration/`; **Connect the shop** goes to `/settings/{service}/connect` |
| Dialog **Items** of a service: items to link, one row each | `components/import/ExternalItemLinker.vue`, `components/import/ExternalItemRow.vue`, `components/import/ExternalItemLinkForm.vue` | `/api/services/.../items` |
| Card **References**, pencil per kind, dialog **Edit the format of {kind}** | `components/settings/ReferenceFormats.vue`, `components/settings/ReferenceFormatForm.vue`, token buttons `components/settings/ReferenceTokens.vue` | `composables/useReferenceFormats.js` |
| Card **Planning**: **Release steps**, margin | `components/settings/PlanningSettingsForm.vue` | `composables/usePlanningSettings.js` |
| Card **Appearance**: **Theme**, **Background**, **Accent** | `components/settings/AppearanceSettings.vue`, `components/ui/BaseColorPicker.vue`, `components/ui/ColorPanel.vue` | `composables/useTheme.js` |

## Sign-in and server-rendered pages

- `/login` redirects to mossyleaf accounts (`src/Presentation/Web/Security/LoginController.php`). The page `pages/LoginPage.vue` only shows when sign-in failed: **Sign in**, the reason (`components/auth/AuthMessage.vue`) and the button **Sign in with mossyleaf**.
- `/login/check` (`LoginCheckController.php`), `/logout` (POST, `LogoutController.php`, form in `layouts/AppLayout.vue`).
- `/settings/{service}/connect` and `/settings/{service}/callback`: OAuth round trip of a connected service, `src/Presentation/Web/Integration/`.
- Twig: `templates/base.html.twig` (HTML head, theme variables, title) and `templates/page.html.twig` (session, preloaded JSON and the Vue mount). There is no other Twig page and no e-mail or PDF.

## Shared building blocks

| Piece | File |
| --- | --- |
| Button (a link when given `href`), icon-only button with tooltip, back link and back button | `components/ui/BaseButton.vue`, `components/ui/IconButton.vue`, `components/ui/BackLink.vue`, `components/ui/BackButton.vue` |
| Delete or risky button with a confirm step | `components/ui/ConfirmButton.vue` |
| Dialog and drawer | `components/ui/BaseModal.vue`, styles `assets/styles/modal.css` |
| Card, notice, callout, empty state | `components/ui/BaseCard.vue`, `components/ui/Notice.vue`, `components/ui/Callout.vue`, `components/ui/EmptyState.vue` |
| Form pieces: row with label, section, collapsible section, action row, error lines | `components/ui/FormField.vue`, `components/ui/FormSection.vue`, `components/ui/FormDisclosure.vue`, `components/ui/FormActions.vue`, `components/ui/FormError.vue`, `components/ui/FieldError.vue` |
| Inputs: select, searchable select, select that can create, checkbox, switch | `components/ui/BaseSelect.vue`, `components/ui/BaseCombobox.vue`, `components/ui/CreatableSelect.vue`, `components/ui/BaseCheckbox.vue`, `components/ui/BaseSwitch.vue` |
| Inputs: number, money (cents), date, date range, color | `components/ui/BaseNumberField.vue`, `components/ui/BaseMoneyField.vue`, `components/ui/BaseDatePicker.vue`, `components/ui/BaseDateRangePicker.vue`, `components/ui/BaseColorPicker.vue` |
| Toggle buttons, option cards, editable list | `components/ui/ChoiceGroup.vue`, `components/ui/RadioCard.vue`, `components/ui/EditableList.vue` |
| Table, sortable header, pagination (20/50/100 per page) | `components/ui/DataTable.vue`, `components/ui/SortableHeader.vue`, `components/ui/TablePagination.vue` |
| Bar for checked rows | `components/ui/SelectionBar.vue` |
| Money, badges, type dot, quantity gap, progress | `components/ui/MoneyAmount.vue`, `components/ui/StatusBadge.vue`, `components/ui/TypeMark.vue`, `components/ui/QuantityGap.vue`, `components/ui/ProgressBar.vue` |
| Chart tooltip | `components/ui/ChartTip.vue` |
| Toasts | `components/ui/ToastHost.vue`, `composables/useToast.js` |
| Language select | `components/ui/LanguageSelect.vue` |

Generic labels (**Cancel**, **Save**, **Edit**, **Delete**, **Add**) are in `i18n/en/common.json` (`t:common.cancel`, `t:common.save`); labels of the building blocks (calendar, pagination, combobox) in `i18n/en/ui.json`. Money is formatted by `composables/useMoney.js`, dates by `composables/useDate.js`.

## Outside the window

| Feature | File |
| --- | --- |
| Console commands a person runs | `src/Infrastructure/Console/GenerateEncryptionKeyCommand.php` (`app:encryption:generate-key`), `src/Infrastructure/Console/CoverRuleDiscountsCommand.php` (`app:orders:cover-rule-discounts`); the SumUp and Etsy debug commands (`app:sumup:transaction`, `app:etsy:receipt`) are in `src/Infrastructure/Connector/SumUp/ShowSumUpTransactionCommand.php` and `src/Infrastructure/Connector/Etsy/ShowEtsyReceiptCommand.php` |
| Translations of server messages | `translations/` (`exceptions`, `pages`, `messages`, `validators`) |
| Seed data for development | `fixtures/` (`make fixtures`) |
| Browser tests of each page | `e2e/tests/` |
| Deploy and release | `Makefile`, `deploy/`, `docker/` |

## From a button to the backend

When a button looks right but does the wrong thing, follow it:

1. The component (a form in `components/<area>/`) emits `saved`; the page passes it a `submit` function taken from a composable (`composables/use<Area>.js`: `useOrders`, `useProducts`, `useEvents`, `usePurchasing`, `usePlanning`...).
2. The composable calls `composables/useApi.js` (`load` to read, `post`, `put`, `patch`, `del` to write) with a URL under `/api/<area>/...`. After a write, the page reloads its data; failures become a toast (`composables/useToast.js`) or field errors in the form.
3. The URL is one invokable controller per route, `src/Presentation/Api/<Context>/<UseCase>Controller.php` (`POST /api/orders` is `src/Presentation/Api/Order/PlaceOrderController.php`), with its request DTO next to it (a `*Payload.php` file).
4. The controller calls one handler, `src/Application/<Context>/<UseCase>/<UseCase>Handler.php`, which works on entities in `src/Domain/<Context>/` and ends with the transaction commit. Business rules are written in `docs/business/`.
5. The page itself comes from `src/Presentation/Web/Page/<Name>PageController.php`, which also lists the API URLs preloaded on the first render (add a URL there when a page loads a new one on mount).

Naming rule: a page `pages/<Name>Page.vue` has the controller `<Name>PageController`, the translation file `i18n/en/<area>.json` and the component folder `components/<area>/`.
