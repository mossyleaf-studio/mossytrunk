# Designs (Créations)

Products are made from **designs** (an illustration) declined onto **gabarits** — generic supports such as a
15×15 print, a glossy sticker or a mat sticker. Each support needs its own adaptations of the design.
Once every declination is ready, **validating** the design creates one product per declination.

| Concept | Fields |
|---|---|
| `Gabarit` | Name (unique per workspace, case-insensitive), product type (required), default selling price, default variants (some of the type's variants), **adaptations** (checklist, unique labels) |
| `DesignCollection` | Name, description, « sur l'établi » flag |
| `Design` | Name, optional collection, notes, status `in_progress` / `validated`, « sur l'établi » flag, validation date |
| `Declination` | Design × gabarit: product name (defaults to the design name), selling price and variants (default to the gabarit's; any of the type's variants can be ticked or unticked, e.g. no A4 for this design), its adaptations (copied from the gabarit when declined) and the ones done, the product created at validation |

Model: `src/Design/Domain/`. A collection or a design can get a release date or event with dated steps: see [planning.md](planning.md).

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| D1 | A design is declined at most once per gabarit; the declination copies the gabarit's selling price, variants and adaptations (later gabarit changes do not alter existing declinations) | `Design::decline()`, `Declination` | `DesignTest` |
| D2 | Adaptations are ticked or unticked one by one; a declination is **ready** when none is left | `Declination::tick()`, `pendingAdaptations()` | `DesignTest` |
| D3 | A new design and a new collection (« collection », `DesignCollection`) are « sur l'établi » (being worked on); either can be set aside (« mis de côté ») or put back; a validated design leaves the bench, whether it is validated by `validate()`, by adopting a product, or by withdrawing its last pending declination (all through `markValidated`, which sets the validation date) | `Design::workOn()`, `DesignCollection::workOn()` | `DesignUseCasesTest` |
| D4 | Validating needs at least one declination, every declination ready, and distinct resulting product names; the API flags a design (and a collection whose designs in progress all are) as `readyToValidate` on the first two conditions | `Design::validate()`, `isReadyToValidate()` | `DesignTest`, `DesignUseCasesTest` |
| D5 | Validation creates one product per declination: type of the gabarit, the declination's name, selling price and variants, a generated reference (P2); stock and buying price start at 0 (P3) | `ValidateDesignHandler` | `DesignUseCasesTest`, `DesignApiTest` |
| D6 | A declination that became a product is frozen (no adjustment or tick). It can still be withdrawn: its product stays in the catalogue, no longer attached to the design. Withdrawing the last pending declination of a design that still has others validates it (`withdraw()` calls `markValidated`: validation date set, off the bench). The design itself stays open: declining it on a new gabarit puts it back « en cours » and on the bench, and validating again creates only the new products. A design with products cannot be deleted | `Declination::assertEditable()`, `Design::produced()` (the only caller of `Declination::linkProduct`, rule `onlyCallers`), `Design::decline()`, `Design::withdraw()`, `Design::validate()`, `DesignRemoval::remove()` | `DesignTest`, `DesignUseCasesTest` |
| D7 | Validating a collection validates each of its designs still in progress, all or nothing | `ValidateCollectionHandler` | `DesignUseCasesTest` |
| D10 | A gabarit can be deleted only when no design is declined on it (withdraw those declinations first) | `DeleteGabaritHandler`, `GabaritInUse` | `DesignApiTest` |
| D9 | Deleting a collection keeps its designs: they move to « Sans collection » | `DeleteCollectionHandler`, `Design::leaveCollection()` | `DesignApiTest` |
| D8 | An **existing product** can get its finished design (named after the product, validated, off the bench) or join an existing design: it becomes a declination on the chosen gabarit with its name, price and variants, all adaptations done. A product belongs to at most one design | `Design::adopt()`, `DesignProductHandler`, `AttachProductToDesignHandler` | `DesignTest`, `DesignUseCasesTest` |

## Use cases & API

| Use case | Endpoint |
|---|---|
| `ListGabarits` / `CreateGabarit` / `UpdateGabarit` / `DeleteGabarit` | `GET /api/gabarits`, `POST /api/gabarits`, `PUT` / `DELETE /api/gabarits/{id}` |
| `ListDesigns` | `GET /api/designs` (collections with their designs, and designs without collection) |
| `CreateDesign` / `UpdateDesign` / `GetDesign` / `DeleteDesign` | `POST /api/designs` (optionally with `gabaritIds`), `GET` / `PUT` / `DELETE /api/designs/{id}` |
| `WorkOn` | `PUT /api/designs/{id}/current`, `PUT /api/design-collections/{id}/current` `{current}` |
| `DeclineDesign` / `WithdrawDeclination` / `AdjustDeclination` | `POST /api/designs/{id}/declinations` `{gabaritId}`, `DELETE` / `PUT /api/designs/{id}/declinations/{declinationId}` |
| `TickAdaptation` | `PUT /api/designs/{id}/declinations/{declinationId}/adaptations` `{adaptation, done}` |
| `ValidateDesign` | `POST /api/designs/{id}/validation`, `POST /api/design-collections/{id}/validation` → `{productsCreated}` |
| `CreateCollection` / `UpdateCollection` / `DeleteCollection` | `POST /api/design-collections`, `PUT` / `DELETE /api/design-collections/{id}` |

## UI

- **Créations** (`/designs`): an index of collections on the left (on-bench collections first with a green dot, then the ones with designs in progress; each with its number of designs in progress (« terminée » when none is left, « vide » without designs); « Sans collection » last) and the selected shelf on the right: « Toutes les créations » is one table with a band per collection (the band's name opens the collection), or one collection with its description, switch « Sur l'établi », delete (trash icon, with confirmation), « Modifier », « Ajouter un design », « Sortir la collection de l'atelier » once every design is ready. A design is listed once. Columns: Nom, Gabarits (blank when the design has none), Avancement (progress bar and « N adaptations à faire », « Prêt à valider » or « Pas encore décliné »; blank once validated), État (pill: « Sorti de l'atelier le … », « Mis de côté », « Prêt » when not validated, on the bench and every adaptation done, else « Sur l'établi »). Within a collection the designs on the bench come first. The toolbar holds the search over design, collection and gabarit names, the tabs « En cours » (default) / « Sortis de l'atelier » / « Tous » and the one count. Search, collection and tab live in the URL (`?q=`, `?collection=` — a collection id or `none` —, `?status=`). On narrow screens the index becomes a select. Header: « Gabarits » (manager), « Nouvelle collection », « Nouveau design » (name, collection, gabarits to start with, notes). The collection field of the design form (new and edit) has a « Nouvelle collection » button next to its select: name, « Créer », and the new collection is picked, what was typed in the design kept; the collection exists (and shows on the page) even if the design is then cancelled. « Sans collection » stays a choice of the select.
- **Design** (`/designs/{id}`): under the title, the collection (link to `/designs?collection=…`) and the design's notes as muted text. Two columns (the second goes below the first under 68.75rem): on the left « Déclinaisons » with the adaptations left and « Décliner sur » buttons for the unused gabarits (also on validated designs), then one card per declination with the adaptation checklist, the line « Deviendra · name · price » with its variants (a pencil opens the product's form: name, selling price, variants; a produced declination has no pencil and links to its product); on the right the « Sur l'établi » switch (none once validated), then the release (own, or inherited and read-only) with its steps and their dates; « Planifier ce design à part » (or « Planifier la sortie » when there is no release at all) is in the page's header. « Sortir de l'atelier » (« Créer les nouveaux produits » once it has products) lists the products it will create.
