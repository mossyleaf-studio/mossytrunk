# Designs (Créations)

Products are made from **designs** (an illustration) declined onto **formats** — generic supports such as a
15×15 print, a glossy sticker or a mat sticker. Each support needs its own adaptations of the design.
A design **declares its variants** (colours or drawings, e.g. green and red), or none. Once every rendition
is ready, **validating** the design creates one product per rendition, each with those variants.

| Concept | Fields |
|---|---|
| `Format` | Name (unique per workspace, case-insensitive), category (required), default selling price, **adaptations** (checklist, unique labels) |
| `DesignCollection` | Name, description, « sur l'établi » flag |
| `Design` | Name, optional collection, notes, status `in_progress` / `validated`, « sur l'établi » flag, validation date, **variants** (labels, unique ignoring case) and the archived ones among them |
| `Rendition` | Design × format: product name (defaults to the design name, see D11) and selling price (defaults to the format's), its adaptations (copied from the format when declined) and the ones done, the product created at validation |

Model: `src/Design/Domain/`. A collection or a design can get a release date or event with dated steps: see [planning.md](planning.md).

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| D1 | A design is declined at most once per format; the rendition copies the format's selling price and adaptations (later format changes do not alter existing renditions) | `Design::decline()`, `Rendition` | `DesignTest` |
| D2 | Adaptations are ticked or unticked one by one; a rendition is **ready** when none is left | `Rendition::tick()`, `pendingAdaptations()` | `DesignTest` |
| D3 | A new design and a new collection (« collection », `DesignCollection`) are « sur l'établi » (being worked on); either can be set aside (« mis de côté ») or put back; a validated design leaves the bench, whether it is validated by `validate()`, by adopting a product, or by withdrawing its last pending rendition (all through `markValidated`, which sets the validation date) | `Design::workOn()`, `DesignCollection::workOn()` | `DesignUseCasesTest` |
| D4 | Validating needs at least one rendition, every rendition ready, and distinct resulting product names; the API flags a design (and a collection whose designs in progress all are) as `readyToValidate` on the first two conditions | `Design::validate()`, `isReadyToValidate()` | `DesignTest`, `DesignUseCasesTest` |
| D5 | Validation creates one product per rendition: category of the format, the rendition's name and selling price, the design's variants that are not archived (none: a unique product), a generated reference (P2); stock and buying price start at 0 (P3) | `ValidateDesignHandler` | `DesignUseCasesTest`, `DesignVariantsTest`, `DesignApiTest` |
| D6 | A rendition that became a product is frozen (no adjustment or tick); its product's variants still follow the design (D12 to D15). It can still be withdrawn: its product stays in the catalogue, no longer attached to the design, and keeps its variants. Withdrawing the last pending rendition of a design that still has others validates it (`withdraw()` calls `markValidated`: validation date set, off the bench). The design itself stays open: declining it on a new format puts it back « en cours » and on the bench, and validating again creates only the new products. A design with products cannot be deleted | `Rendition::assertEditable()`, `Design::produced()` (the only caller of `Rendition::linkProduct`, rule `onlyCallers`), `Design::decline()`, `Design::withdraw()`, `Design::validate()`, `DesignRemoval::remove()` | `DesignTest`, `DesignUseCasesTest` |
| D7 | Validating a collection validates each of its designs still in progress, all or nothing | `ValidateCollectionHandler` | `DesignUseCasesTest` |
| D10 | A format can be deleted only when no design is declined on it (withdraw those renditions first). Discount conditions targeting it are removed with it, unless one is the only condition of a discount (change or delete that discount first) | `DeleteFormatHandler`, `FormatInUse`, `FormatRemovedFromDiscounts`, `OnlyEligibleFormat` | `DesignApiTest`, `DiscountRuleUseCasesTest` |
| D9 | Deleting a collection keeps its designs: they move to « Sans collection » | `DeleteCollectionHandler`, `Design::leaveCollection()` | `DesignApiTest` |
| D8 | An **existing product** can get its finished design (named after the product, validated, off the bench) or join an existing design: it becomes a rendition on the chosen format with its name and price, all adaptations done. Its variants join the design's, and the ones new to the design are offered on the design's other products (D12). A product belongs to at most one design | `Design::adopt()`, `DesignProductHandler`, `AttachProductToDesignHandler` | `DesignTest`, `DesignUseCasesTest`, `DesignVariantsTest` |
| D11 | Two formats of one category would give two products of the same name, so the design's renditions in that category that still have the design's name take the format's name after it (« Renard Tirage A3 », « Renard Tirage 15×15 »); a typed name is kept, and so is the name of a product already created | `Design::decline()`, `Renditions::nameApart()` | `DesignTest`, `DesignVariantsTest` |
| D12 | **Adding** a variant to a design offers it on all its products, with zero stock (a product that had no variant moves its stock to it). It can be unticked on a product that is not made in it | `AddDesignVariantHandler`, `OfferProductsVariant` | `DesignVariantsTest` |
| D13 | **Renaming** a variant renames it on all the design's products and everywhere they appear, past orders included (as P22). The category keeps the old label when another of its products still has it | `RenameDesignVariantHandler`, `RenameProductsVariant` | `DesignVariantsTest` |
| D14 | A variant can be **archived**: it stays on the products having it, history kept, but is no longer offered by the pickers, the catalogue export or a validation. It can be unarchived | `ArchiveDesignVariantHandler`, `Product::archiveVariant()` | `DesignVariantsTest`, `ProductTest` |
| D15 | **Removing** a variant takes it off the design and its products. It is refused once it has been sold or stocked on one of them, or is on a supplier order, received or not (archive it instead), and while a discount targets it on one of them | `RemoveDesignVariantHandler`, `WithdrawProductsVariant`, `VariantHistory`, `VariantSoldOrStocked`, `VariantInUse` | `DesignVariantRemovalTest`, `DesignedVariantsTest` |

## Use cases & API

| Use case | Endpoint |
|---|---|
| `ListFormats` / `CreateFormat` / `UpdateFormat` / `DeleteFormat` | `GET /api/formats`, `POST /api/formats`, `PUT` / `DELETE /api/formats/{id}` |
| `ListDesigns` | `GET /api/designs` (collections with their designs, and designs without collection) |
| `CreateDesign` / `UpdateDesign` / `GetDesign` / `DeleteDesign` | `POST /api/designs` (optionally with `formatIds` and `variants`), `GET` / `PUT` / `DELETE /api/designs/{id}` |
| `WorkOn` | `PUT /api/designs/{id}/current`, `PUT /api/design-collections/{id}/current` `{current}` |
| `DeclineDesign` / `WithdrawRendition` / `AdjustRendition` | `POST /api/designs/{id}/renditions` `{formatId}`, `DELETE` / `PUT /api/designs/{id}/renditions/{renditionId}` |
| `TickAdaptation` | `PUT /api/designs/{id}/renditions/{renditionId}/adaptations` `{adaptation, done}` |
| `ValidateDesign` | `POST /api/designs/{id}/validation`, `POST /api/design-collections/{id}/validation` → `{productsCreated}` |
| `AddDesignVariant` / `RenameDesignVariant` | `POST /api/designs/{id}/variants` `{label}`, `POST /api/designs/{id}/variant-renaming` `{from, to}` |
| `ArchiveDesignVariant` / `RemoveDesignVariant` | `PUT /api/designs/{id}/variant-archiving` `{label, archived}`, `POST /api/designs/{id}/variant-removal` `{label}` |
| `CreateCollection` / `UpdateCollection` / `DeleteCollection` | `POST /api/design-collections`, `PUT` / `DELETE /api/design-collections/{id}` |

## UI

- **Créations** (`/designs`): an index of collections on the left (on-bench collections first with a green dot, then the ones with designs in progress; each with its number of designs in progress (« terminée » when none is left, « vide » without designs); « Sans collection » last) and the selected shelf on the right: « Toutes les créations » is one table with a band per collection (the band's name opens the collection), or one collection with its description, switch « Sur l'établi », delete (trash icon, with confirmation), « Modifier », « Ajouter un design », « Sortir la collection de l'atelier » once every design is ready. A design is listed once. Columns: Nom, Formats (blank when the design has none), Avancement (progress bar and « N adaptations à faire », « Prêt à valider » or « Pas encore décliné »; blank once validated), État (pill: « Sorti de l'atelier le … », « Mis de côté », « Prêt » when not validated, on the bench and every adaptation done, else « Sur l'établi »). Within a collection the designs on the bench come first. The toolbar holds the search over design, collection and format names, the tabs « En cours » (default) / « Sortis de l'atelier » / « Tous » and the one count. Search, collection and tab live in the URL (`?q=`, `?collection=` — a collection id or `none` —, `?status=`). On narrow screens the index becomes a select. Header: « Formats » (manager), « Nouvelle collection », « Nouveau design » (name, collection, formats to start with, variants, notes). The collection field of the design form (new and edit) has a « Nouvelle collection » button next to its select: name, « Créer », and the new collection is picked, what was typed in the design kept; the collection exists (and shows on the page) even if the design is then cancelled. « Sans collection » stays a choice of the select.
- **Design** (`/designs/{id}`): under the title, the collection (link to `/designs?collection=…`) and the design's notes as muted text. Two columns (the second goes below the first under 68.75rem): on the left « Déclinaisons » with the adaptations left and « Décliner sur » buttons for the unused formats (also on validated designs), then one card per rendition with the adaptation checklist, the line « Deviendra · name · price » with the variants it will have (a pencil opens the product's form: name, selling price; a produced rendition has no pencil, shows no variants and links to its product); on the right the « Sur l'établi » switch (none once validated), the « Variantes » section (add, rename, archive or unarchive, remove; each saved at once), then the release (own, or inherited and read-only) with its steps and their dates; « Planifier ce design à part » (or « Planifier la sortie » when there is no release at all) is in the page's header. « Sortir de l'atelier » (« Créer les nouveaux produits » once it has products) lists the products it will create.
