# Designs (Créations)

Products are made from **designs** (an illustration) declined onto **categories** (Print, Sticker…). A category gives
the formats and their usual prices, a design gives its **variants** (the colours or drawings it exists in).
**One design in one category is one product**, whatever its formats and variants: validating the design creates it.

| Concept | Fields |
|---|---|
| `DesignCollection` | Name, description, « sur l'établi » flag |
| `Design` | Name, optional collection, notes, **variants** (labels, or none; some archived), status `in_progress` / `validated`, « sur l'établi » flag, validation date |
| `Rendition` | Design × category: product name (defaults to the design name) and **a price per format** among the category's (all the active ones ticked at first, each at its usual price; one price for a category without formats), the product created at validation |

Model: `src/Design/Domain/`. A collection or a design can get a release date or event with dated steps: see [planning.md](planning.md).

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| D1 | A design is declined at most once per category; the rendition takes the category's active formats and usual prices (later changes of those prices do not alter it). Its formats are only the category's, and a category with formats needs at least one | `Design::decline()`, `Rendition` | `DesignTest` |
| D3 | A new design and a new collection (« collection », `DesignCollection`) are « sur l'établi » (being worked on); either can be set aside (« mis de côté ») or put back; a validated design leaves the bench, whether it is validated by `validate()`, by adopting a product, or by withdrawing its last pending rendition (all through `markValidated`, which sets the validation date) | `Design::workOn()`, `DesignCollection::workOn()` | `DesignUseCasesTest` |
| D4 | Validating needs at least one rendition and distinct resulting product names; the API flags a design (and a collection whose designs in progress all are) as `readyToValidate` on those two conditions | `Design::validate()`, `isReadyToValidate()` | `DesignTest`, `DesignUseCasesTest` |
| D5 | Validation creates one product per rendition: its category, name and format prices, sold in every combination « format · variant » of the rendition's formats and the design's active variants (formats alone without variants, variants alone without formats, a unique product with neither), a generated reference (P2); stock and buying price start at 0 (P3) | `ValidateDesignHandler`, `Rendition::soldAs()` | `DesignUseCasesTest`, `DesignApiTest` |
| D6 | A rendition that became a product is frozen (no adjustment). Formats are then added on the product, which creates the combinations with the design's active variants. It can still be withdrawn: its product stays in the catalogue, no longer attached to the design. Withdrawing the last pending rendition of a design that still has others validates it (`withdraw()` calls `markValidated`: validation date set, off the bench). The design itself stays open: declining it on a new category puts it back « en cours » and on the bench, and validating again creates only the new products. A design with products cannot be deleted | `Rendition::assertEditable()`, `Design::produced()` (the only caller of `Rendition::linkProduct`, rule `onlyCallers`), `Design::decline()`, `Design::withdraw()`, `Design::validate()`, `DesignRemoval::remove()` | `DesignTest`, `DesignUseCasesTest` |
| D7 | Validating a collection validates each of its designs still in progress, all or nothing | `ValidateCollectionHandler` | `DesignUseCasesTest` |
| D9 | Deleting a collection keeps its designs: they move to « Sans collection » | `DeleteCollectionHandler`, `Design::leaveCollection()` | `DesignApiTest` |
| D8 | An **existing product** can get its finished design (named after the product, validated, off the bench) or join an existing design not yet declined in its category: it becomes the rendition of that category with its name, formats and prices, and its variants are added to the design's (the other products of the design get them, D12). A product belongs to at most one design | `Design::adopt()`, `ProductAdoption`, `DesignProductHandler`, `AttachProductToDesignHandler` | `DesignTest`, `DesignUseCasesTest` |
| D10 | A category used by a rendition cannot be deleted (P26) | `DeleteCategoryHandler`, `CategoryStillUsed` | `DesignUseCasesTest` |
| D11 | A design's variants are non-empty, unique ignoring case and hold no ` · ` | `DesignVariants` | `DesignVariantsTest` |
| D12 | **Adding** a variant to a design offers it on all its products, in each of their formats, with zero stock; a combination not made can be unticked on the product. The first variant of a product takes over what it holds and sold (P27) | `AddDesignVariantHandler`, `OfferProductsVariant` | `DesignVariantsTest` |
| D13 | **Renaming** a variant renames it on the design, all its products and everywhere they appear, past orders included (P22) | `RenameDesignVariantHandler`, `RenameProductsVariant` | `DesignVariantsTest` |
| D14 | **Removing** a variant takes it off the design and its products; refused once it was sold, stocked, is on a supplier order, or is targeted by a discount | `RemoveDesignVariantHandler`, `WithdrawProductsVariant`, `VariantHistory` | `DesignVariantsTest`, `WithdrawProductsVariantTest` |
| D15 | A variant can be **archived** instead: no longer offered on the design's products or new renditions, their stock and history kept; it can be restored | `ArchiveDesignVariantHandler`, `ProductVariants::archiving()` | `DesignVariantsTest` |

## Use cases & API

| Use case | Endpoint |
|---|---|
| `ListDesigns` | `GET /api/designs` (collections with their designs, and designs without collection) |
| `CreateDesign` / `UpdateDesign` / `GetDesign` / `DeleteDesign` | `POST /api/designs` (optionally with `categoryIds` and `variants`), `GET` / `PUT` / `DELETE /api/designs/{id}` |
| `WorkOn` | `PUT /api/designs/{id}/current`, `PUT /api/design-collections/{id}/current` `{current}` |
| `DeclineDesign` / `WithdrawRendition` / `AdjustRendition` | `POST /api/designs/{id}/renditions` `{categoryId}`, `DELETE` / `PUT /api/designs/{id}/renditions/{renditionId}` `{productName, formatPrices: {format: cents}}` (`""` for a category without formats) |
| `AddDesignVariant` / `RenameDesignVariant` / `ArchiveDesignVariant` / `RemoveDesignVariant` | `POST /api/designs/{id}/variants` `{label}`, `POST …/variant-renaming` `{from, to}`, `PUT …/variant-archiving` `{label, archived}`, `POST …/variant-removal` `{label}` |
| `ValidateDesign` | `POST /api/designs/{id}/validation`, `POST /api/design-collections/{id}/validation` → `{productsCreated}` |
| `CreateCollection` / `UpdateCollection` / `DeleteCollection` | `POST /api/design-collections`, `PUT` / `DELETE /api/design-collections/{id}` |

## UI

- **Créations** (`/designs`): an index of collections on the left (on-bench collections first with a green dot, then the ones with designs in progress; each with its number of designs in progress (« terminée » when none is left, « vide » without designs); « Sans collection » last) and the selected shelf on the right: « Toutes les créations » is one table with a band per collection (the band's name opens the collection), or one collection with its description, switch « Sur l'établi », delete (trash icon, with confirmation), « Modifier », « Ajouter un design », « Sortir la collection de l'atelier » once every design is ready. A design is listed once. Columns: Nom, Catégories (blank when the design is declined on none), État (pill: « Sorti de l'atelier le … », « Mis de côté », « Pas encore décliné », « Prêt » when ready to validate (D4), else « Sur l'établi »). Within a collection the designs on the bench come first. The toolbar holds the search over design, collection and category names, the tabs « En cours » (default) / « Sortis de l'atelier » / « Tous » and the one count. Search, collection and tab live in the URL (`?q=`, `?collection=` — a collection id or `none` —, `?status=`). On narrow screens the index becomes a select. Header: « Nouvelle collection », « Nouveau design » (name, collection, categories to decline it on, variants, notes). The collection field of the design form (new and edit) has a « Nouvelle collection » button next to its select: name, « Créer », and the new collection is picked, what was typed in the design kept; the collection exists (and shows on the page) even if the design is then cancelled. « Sans collection » stays a choice of the select.
- **Design** (`/designs/{id}`): under the title, the collection (link to `/designs?collection=…`) and the design's notes as muted text. Two columns (the second goes below the first under 68.75rem): on the left « Déclinaisons » with « Décliner sur » buttons for the unused categories (also on validated designs), then one card per category with the line « Deviendra · name · price » and its formats and variants (a pencil opens the product's form: name, formats, a price per format; a produced rendition has no pencil and links to its product); on the right the « Sur l'établi » switch (none once validated), « Variantes » (add, rename, archive, restore, remove), then the release (own, or inherited and read-only) with its steps and their dates; « Planifier ce design à part » (or « Planifier la sortie » when there is no release at all) is in the page's header. « Sortir de l'atelier » (« Créer les nouveaux produits » once it has products) lists the products it will create.
