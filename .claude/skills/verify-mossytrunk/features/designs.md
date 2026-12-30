# Designs (Créations)

Designs are drafted in collections, declined onto categories (Print, Sticker), each in the category's formats and the design's variants, then released from the workshop, which creates products.

## Sub-features

- `page`: `/designs` "Créations": left list "Collections" with "Toutes les créations" and "Sans collection"; one table Nom, Catégories, État (pill "Pas encore décliné", "Prêt", "Sur l'établi", "Mis de côté", "Sorti de l'atelier le …"), a band per collection in "Toutes les créations", designs on the bench first; the toolbar holds the search "Rechercher un design, une collection, une catégorie", the status filter and "{n} motifs".
- `status-filter`: "Statut des designs": "En cours", "Sortis de l'atelier", "Tous".
- `shelf`: a collection's designs with status, "Mis de côté", "Pas encore décliné", "Sorti de l'atelier le …"; switch "Sur l'établi"; "Ajouter un design".
- `new-collection`: "Nouvelle collection" (Nom, Description); edit; delete ("Supprimer la collection {nom}").
- `new-design`: "Nouveau design" (Nom du design, Collection with a button "Nouvelle collection": "Nom de la nouvelle collection", "Créer", Décliner sur: one chip per category, Variantes: typed, Entrée; Notes), "Commencer le design".
- `release-collection`: "Sortir la collection de l'atelier" then "Sortir {n} designs": creates the products of its designs in progress.
- `release-plan`: "Planifier la sortie" (Moment de la sortie: "Une date" or "Un événement", two cards as wide as their text (then a framed list of radios "Événement" without dots, a check mark on the chosen row, scrolling only above six events, each with name, place and dates, "Pas confirmé" with a dashed circle on those to apply or applied; a green box gives the ready-by day; the timeline header carries the same mark and "Estimation" for an approximate month), Étapes: add, move, remove, "Par design", "Attente"), "Planifier la sortie"; timeline "Sortie le …" with edit and cancel.
- `design-detail`: `/designs/{id}`: collection link and notes under the title, "Modifier", "Supprimer" (only without products), "Sortir de l'atelier" (confirm "Créer {n} produits"; "Créer les nouveaux produits" once it has products); left column "Déclinaisons" with "Décliner sur" buttons per category not yet used; one card per category, with the line "Deviendra · name · price · formats · variants" and its pencil "Modifier le produit {nom}" opening "Nom du produit", "Formats" (chips), "Prix {format}" (or "Prix de vente" without formats), "Enregistrer la déclinaison"; "Voir le produit", "Retirer la déclinaison"; right column: switch "Sur l'établi" (until validated), "Variantes" (field "Nouvelle variante", "Renommer/Archiver/Désarchiver/Retirer {variante}"), the release timeline; "Planifier ce design à part" in the page header.
- `design-plan`: the design's own release plan, or "Sortie de la collection {nom}" with "Planifier ce design à part".

## How to get to it (user POV)

- Menu "Créations"; a design row; a product's "Créer son design"; a release's name on the planning or on an event's "Préparation" card.
- "Sortir de l'atelier" ("Créer {n} produits") needs a rendition; "Décliner sur" needs categories.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixture data used: categories "Print" (formats A5, A4, A3 with usual prices) and "Sticker" (no format, usual price 4 €), and the planning template of four steps. The recipe creates its own collection "Verify collection" and designs "Verify Alpha" and "Verify Beta".
- Run `verify run .claude/skills/verify-mossytrunk/steps/designs.mjs` for the whole journey; the bullets below are its steps in order. It mutates data and creates three products: `verify reset` afterwards.

- **New collection from a new design.** In "Nouveau design" fill "Nom du design", click the button "Nouvelle collection", fill "Nom de la nouvelle collection", click `getByRole('button', { name: 'Créer', exact: true })`: the collection select shows the new name and the design name is kept; "Annuler" and the collection is in the "Collections" list.
- **New collection.** `getByRole('button', { name: 'Nouvelle collection' })`; fill "Nom" `Verify collection` and "Description", click "Créer la collection". Toast "Collection « Verify collection » créée." and it appears in the "Collections" list.
- **Plan the collection release.** Click the collection in `getByRole('navigation', { name: 'Collections' })`; in its shelf (`getByRole('region', { name: 'Verify collection' })`) click "Planifier la sortie", `fillDate(getByRole('group', { name: 'Date de sortie' }), <today + 60 days>)`, `getByRole('button', { name: 'Planifier la sortie', exact: true })`. Toast "Sortie de « Verify collection » planifiée." and the timeline "Planning de sortie" shows "Sortie le …".
- **New design declined on a category.** In the shelf click "Ajouter un design"; fill "Nom du design" `Verify Alpha`, click the chip "Print", type `vert` in "Nouvelle variante" and press Enter, fill "Notes", "Commencer le design". Toast "Design « Verify Alpha » commencé." and the browser goes to `/designs/{id}` with the card "Print" showing "A5, A4, A3 · vert".
- **Plan a release for the design alone.** The page says "Sortie de la collection Verify collection"; click "Planifier ce design à part", date today + 50 days, "Planifier la sortie". Toast "Sortie de « Verify Alpha » planifiée." and the inherited line disappears.
- **Decline onto another category.** `getByRole('button', { name: 'Sticker', exact: true })`. Toast "Décliné en « Sticker »." and an article "Sticker" appears. In it click the pencil `getByRole('button', { name: /Modifier le produit/ })`, fill "Nom du produit" `Verify Alpha sticker` and click "Enregistrer la déclinaison". Toast "Déclinaison « Sticker » enregistrée."
- **Add a variant.** In "Variantes" type `rouge` in "Nouvelle variante" and press Enter. Toast "Variante « rouge » ajoutée."
- **Validate into products.** `getByRole('button', { name: "Sortir de l'atelier" })`, then in the alert dialog "Créer {n} produits" ("Sortir {nom} de l'atelier ?"). Toast "Sorti de l'atelier : 2 produits créés." and each card shows "Voir le produit".
- **Add, archive and remove a variant on a validated design.** Add `bleu` (the products get it), click "Archiver bleu" (toast "Variante « bleu » archivée."), then "Retirer bleu" and "Retirer bleu" in the alert dialog, which says it leaves every product of the design (toast "Variante « bleu » retirée.").
- **Release the collection.** Back on the shelf, "Ajouter un design" `Verify Beta` with the chip "Sticker". On the shelf click `getByRole('button', { name: "Sortir la collection de l'atelier" })` and "Sortir 1 design". Toast "Collection « Verify collection » sortie de l'atelier : 1 produit créé."
- **Proof.** Screenshots saved by the script, in order: `designs-page`, `collection-filled`, `collection-saved`, `collection-release-filled`, `collection-release-saved`, `new-design-Verify Alpha-filled`, `new-design-Verify Alpha-saved`, `design-release-filled`, `design-release-saved`, `rendition-filled`, `rendition-saved`, `variant-added`, `design-validated`, `variant-archived`, `variant-removed`, `new-design-Verify Beta-filled`, `new-design-Verify Beta-saved`, `collection-ready`, `collection-validated`. Then, each returning the expected rows:
  - `verify sql "select name, description from design_collection where name = 'Verify collection'"` returns `Verify collection|Collection de vérification`.
  - `verify sql "select name, status, variants::text from design where name like 'Verify%' order by name"` returns `Verify Alpha|validated|["vert","rouge"]` and `Verify Beta|validated|[]`.
  - `verify sql "select d.name, c.name, dc.product_name, dc.prices::text, dc.product_id is not null from design_rendition dc join design d on d.id = dc.design_id join category c on c.id = dc.category_id where d.name like 'Verify%' order by 1, 2"` returns `Verify Alpha|Print|Verify Alpha|{"A5":1200,"A4":1500,"A3":2000}|t`, `Verify Alpha|Sticker|Verify Alpha sticker|{"":400}|t`, `Verify Beta|Sticker|Verify Beta|{"":400}|t`.
  - `verify sql "select p.name, p.selling_price_cents, jsonb_array_length(p.variants::jsonb) from product p where p.name like 'Verify%' order by p.name"` returns `Verify Alpha|1200|6`, `Verify Alpha sticker|400|2`, `Verify Beta|400|0` (products created, `bleu` gone).
  - `verify sql "select coalesce(c.name, d.name), r.day from release_plan r left join design_collection c on c.id = r.collection_id left join design d on d.id = r.design_id where coalesce(c.name, d.name) like 'Verify%' order by 1"` returns `Verify Alpha|<today + 50 days>` and `Verify collection|<today + 60 days>` (the script prints both dates as `proof: release days`).

## Gotchas

- A collection on the workbench (a new one is) shows a dot named "Sur l'établi" before its name in the "Collections" list, so its button's name starts with "Sur l'établi": match the collection name unanchored.
- Fixtures: collection "Sous-bois" with designs "Lichen" (variants Jour and Nuit, on Print and Sticker) and "Cèpe" (on Sticker). The recipe leaves them alone.
- Not driven: renaming a variant, collection edit and delete, design edit and delete, "Retirer la déclinaison", the "Sur l'établi" switch, "Mis de côté", cancelling a release, and the search box (it sits in the table toolbar). No missing precondition; add them to the recipe when a change touches them.
- Layout check (not scripted): at 1440 the design page shows the renditions on the left and the release on the right, below 68.75rem (1100px) and at 390 the release goes under the renditions with no page scroll; the list's table scrolls inside its card at 390.
- Layout check (not scripted): On a design's page with a planned release, each step of the timeline sits in the side column, narrower than 40rem, so its checkbox and label share a row and its dates and pill stack under them (a grid of four columns in a wider container).
