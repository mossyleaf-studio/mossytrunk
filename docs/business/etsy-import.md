# Etsy import

The workspace connects its Etsy shop once; its **paid receipts** then go through the generic [import](imports.md). This page lists what is specific to Etsy.

Configuration: « Paramètres › Services connectés › Ajouter un service › Etsy »: each workspace brings its own Etsy developer app — « Keystring » and « Shared secret » (stored encrypted); the app must declare the return address shown in the form, `<site>/settings/etsy/callback`. Then « Connecter la boutique ».
Defaults: sales **online** (no event), unknown items **ask me**, line prices **listed**.

Code: `src/Integration/Infrastructure/Connector/Etsy/` — `EtsyConnector` (`AuthorizingConnector`), `EtsyShopApi`, `EtsyListingsApi` and `EtsyOAuth` (HTTP only, over `EtsyHttp`, one port each: `EtsyShopGateway`, `EtsyListingsGateway`, `EtsyOAuthGateway`; `EtsyShopApi::paidReceipts()` returns the raw `EtsyReceipts`, the connector computes the fees with `EtsyFees` and maps them with `EtsyPayloadMapper`), `FakeEtsyGateway` (test env, implements the three ports, serves raw receipts and never computes a fee: fake consent that redirects straight back, fixtures `tests/Fixtures/etsy/receipts.json` and `ledger.json`), `ShowEtsyReceiptCommand` (`app:etsy:receipt <order number> --workspace=…`: prints the receipt, its payments and the ledger entries tied to it as Etsy returns them, with the fee read from them — to check Y7 and Y8 on a real order), `app:orders:settle-charge <reference> --workspace=…` (an Etsy order recorded below what Etsy charged, I16).

## What is read from Etsy

- OAuth 2 with PKCE (scopes `transactions_r shops_r listings_r listings_w`: a shop connected before the catalogue features must be connected again, Etsy otherwise refuses with « reconnectez la boutique »); the shop id/name and token expiry are on the service connection, the access and refresh tokens are encrypted workspace secrets.
- `GET /v3/application/shops/{shop}/receipts?was_paid=true` (pages of 100), with `min_created` set to the import window (I15) once something was imported; the ledger and payments below follow, since they start at the oldest receipt read.
- `GET /v3/application/shops/{shop}/payment-account/ledger-entries` from the oldest receipt read to now (30-day windows, pages of 100) and `GET /v3/application/shops/{shop}/receipts/{receipt}/payments` for each receipt, to know its fee (Y7).
- Mapping: receipt id = external id, reference `ETSY-<receipt id>`; line = listing id (external reference), title, SKU, variations joined with « / », quantity, price; charged = Σ lines − `discount_amt`; shipping = `total_shipping_cost`; payment « Carte ».

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| Y1 | Connecting goes through Etsy's consent page; the `state` returned must match the one kept in the session, otherwise the connection is refused | `ConnectServiceController`, `ServiceCallbackController`, `AuthorizationFlow` | `ServiceAuthorizationTest` |
| Y1b | Saving other app keys disconnects the shop (see [imports.md](imports.md) I2) | `UpdateConnectionHandler` | `ServiceConnectionUseCasesTest` |
| Y2 | The access token (1 h) is renewed with the refresh token when it expires, and saved before the import or publication goes on, so a failure after it keeps the new token; disconnecting forgets both tokens and the shop, imported orders stay. The renewal runs **inside the workspace lock**: the tokens are read again from the database under the lock and the remote refresh is called only if the token is still expired, so two operations started together with an expired token refresh it once (Etsy refuses a refresh token already spent) | `TokenRotation`, `ServiceCredentials`, `ServiceTokens`, `DisconnectServiceHandler` | `ImportEtsySalesTest`, `ConcurrentTokenRefreshTest` |
| Y3 | A receipt already imported is skipped (see I3) | `ImportSalesHandler` | `ImportEtsySalesTest` |
| Y4 | A receipt line is matched by the listing's link, else **SKU = product reference**, else **title = product display name**; a product with variants needs the variation to equal one of its variants (see I5) | `ExternalItemResolver` | `ImportEtsySalesTest`, `ImportPoliciesTest` |
| Y5 | A receipt with an unmatched line waits; its listing is remembered « à associer » (see I6). A bundle listing is linked to the products it holds, with their quantities (see I13) | `ExternalItemResolver`, `LinkExternalItemHandler` | `ImportEtsySalesTest`, `etsy.spec.ts` |
| Y6 | Items at the price paid on Etsy; the Etsy discount is kept as « Remise Etsy »; the **shipping charged** is part of the order total (so of the turnover); stock is taken like any sale | `Order::imported()`, `LinePrices::Listed` | `OrderTest`, `ImportEtsySalesTest` |
| Y7 | The sale keeps the **fee Etsy took** (see I12): the processing fee of its payments (`adjusted_fees`, else `posted_fees`, else `amount_fees`: Etsy takes it out of the payment and does not write it in the ledger) plus the opposite of the sum of the shop ledger entries tied to the receipt — by `reference_id` to the receipt, one of its transactions or its payment, or by `parent_entry_id` to such an entry (the VAT on fees) — leaving out the money of the sale itself (`PAYMENT…`, `REFUND_GROSS`), processing fees already counted on the payment (`…processing_fee` but the VAT on them), payouts (`DISBURSE…`) and the sales tax Etsy collects (`sales_tax…`): transaction, shipping, regulatory operating and offsite ads fees with their VAT, the VAT on processing fees, minus the fees Etsy refunded. Listing fees are tied to a listing, not a sale, and are left out. The fee stays unknown until the receipt has a payment, and a later import fills it | `EtsyFees`, `EtsyConnector::sales()`, `EtsyShopApi::paidReceipts()` | `EtsyFeesTest`, `EtsyConnectorSalesTest`, `EtsyApiGatewayTest`, `ImportEtsySalesTest` |
| Y8 | A receipt whose `status` is `Canceled` is a cancelled sale (see I14), cancelled on its `update_timestamp` | `EtsyPayloadMapper` | `EtsyPayloadMapperTest`, `ImportEtsySalesTest` |

## Catalogue

Etsy's sales already identify an item by its **listing id** (and SKU), so links are exact. Paramètres › Services connectés › Etsy:

| # | Rule | Where | Tests |
|---|---|---|---|
| Y10 | « Importer le catalogue » reads the shop's **active listings** with their inventory (`GET /v3/application/shops/{shop}/listings?state=active&includes=Inventory`) and resolves each listing, or each of its variations (values joined « / », as receipts give them), like a sale line (I5, SKU first): it links the item a later sale of that listing will use, creates no order and moves no stock; unmatched ones are left « à associer » or created per the option (I6) | `ReadCatalogueHandler`, `CatalogueLinker`, `EtsyCatalogueMapper` | `EtsyCatalogueTest` |
| Y11 | « Écrire les références sur Etsy » (confirmed first) writes, on every listing linked to a product, its **reference as SKU** — `<reference>-<variant>` for a variation linked to a variant — through `PUT /v3/application/listings/{id}/inventory`; the inventory is sent back as read (products, property values, prices, quantities, enabled flags, processing profiles), only SKUs change, and `sku_on_property` lists the varying properties when variations get different SKUs. A listing whose SKUs are already right is not written; unlinked variations keep their SKU | `PublishReferencesHandler`, `EtsyInventorySkus` | `EtsyInventorySkusTest`, `EtsyCatalogueTest` |
| Y12 | A sale whose SKU is `<reference>-<variant>` sells that variant even on a listing never linked (see I5) | `ExternalItemMatcher::bySku()` | `EtsyCatalogueTest` |
| Y13 | No listing is created on Etsy: a listing needs a category, a shipping profile and photos that MossyTrunk does not hold | — | — |
| Y15 | Every request goes through `EtsyHttp`. A **429** is retried after the delay of Etsy's `Retry-After` header (1 s without it, 10 s at most), 4 attempts in all, then Etsy is unreachable; a **401** (refused token) asks the user to reconnect (« not connected »), a 403 reports the missing permission. A token answer without `access_token` is refused (Etsy unreachable) instead of storing empty tokens | `EtsyHttp::call()`, `EtsyOAuth::tokens()` | `EtsyApiGatewayTest` |
