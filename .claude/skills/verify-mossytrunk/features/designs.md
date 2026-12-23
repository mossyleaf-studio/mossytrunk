# Designs (Créations)

Designs are drafted in collections, declined onto formats ( a print format, a sticker finish), then released from the workshop, which creates products.

## Sub-features

- `page`: `/designs` "Créations": left list "Collections" with "Toutes les créations" and "Sans collection"; one table Nom, Formats, Avancement (bar, "N adaptations à faire", "Prêt à valider", "Pas encore décliné"), État (pill "Prêt", "Sur l'établi", "Mis de côté", "Sorti de l'atelier le …"), a band per collection in "Toutes les créations", designs on the bench first; the toolbar holds the search "Rechercher un design, une collection, un format", the status filter and "{n} motifs".
- `status-filter`: "Statut des designs": "En cours", "Sortis de l'atelier", "Tous".
- `shelf`: a collection's designs with status, "Mis de côté", "Pas encore décliné", "Sorti de l'atelier le …"; switch "Sur l'établi"; "Ajouter un design".
- `formats`: button "Formats": list, add or edit (Catégorie and Nom "Tirage 15×15, Sticker mat…" on one row, Prix de vente, "Adaptations à faire" such as "Fond perdu 3 mm"), delete.
- `new-collection`: "Nouvelle collection" (Nom, Description); edit; delete ("Supprimer la collection {nom}").
- `new-design`: "Nouveau design" (Nom du design, Collection with a button "Nouvelle collection": "Nom de la nouvelle collection", "Créer", Décliner sur, Variantes, Notes), "Commencer le design".
- `release-collection`: "Sortir la collection de l'atelier" then "Sortir {n} designs": creates the products of its designs in progress.
- `release-plan`: "Planifier la sortie" (Moment de la sortie: "Une date" or "Un événement", Étapes: add, move, remove, "Par design", "Attente"), "Planifier la sortie"; timeline "Sortie le …" with edit and cancel.
- `design-detail`: `/designs/{id}`: collection link and notes under the title, "Modifier", "Supprimer", "Sortir de l'atelier" (confirm "Créer {n} produits"); left column "Déclinaisons" with "N adaptations à faire" and "Décliner sur" buttons per format; one card per rendition with its checklist "Adaptations {format}", the line "Deviendra · name · price" and its pencil "Modifier le produit {nom}" opening "Nom du produit", "Prix de vente", "Enregistrer la déclinaison" (the line shows the design's variants until the product is created); "Voir le produit", "Retirer la déclinaison"; "Prête" / "N à adapter"; right column: switch "Sur l'établi", the "Variantes" section, the release timeline; "Planifier ce design à part" in the page header.
- `design-variants`: section "Variantes" on a design's page: "Nouvelle variante" + Enter, "Renommer {variante}" ("Nouveau nom de {variante}"), "Archiver" / "Désarchiver {variante}", "Retirer {variante}"; each is saved at once and reaches the design's products; "Retirer" is refused (error under the list) once the variant was sold, stocked or put on a supplier order; a variant typed while another is being saved stays in the field.
- `discard-guard`: the "Formats" dialog asks "Abandonner la saisie ?" while its form holds typed text.
- `design-plan`: the design's own release plan, or "Sortie de la collection {nom}" with "Planifier ce design à part".

## How to get to it (user POV)

- Menu "Créations"; a design row; a product's "Créer son design"; the planning's release timelines.
- "Sortir de l'atelier" ("Créer {n} produits") needs every rendition ready; "Décliner sur" needs formats.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixture data used: category "Sticker" with formats "Sticker brillant" (adaptations "Détourage", "Contour de découpe") and "Sticker mat" (plus "Contraste renforcé"), and the planning template of four steps. The recipe creates its own format "Verify carte", collection "Verify collection" and designs "Verify Alpha" and "Verify Beta".
- Run `verify run .claude/skills/verify-mossytrunk/steps/designs.mjs` for the whole journey; the bullets below are its steps in order. It mutates data and creates three products: `verify reset` afterwards.

- **New format.** Open `/designs`, `getByRole('button', { name: 'Formats', exact: true })`; in the dialog fill "Nom du format" `Verify carte`, choose category `Sticker`, "Prix de vente" `3`, type `Marges 5 mm` in "Nouvelle adaptation" and press Enter, click "Ajouter le format". Toast "Format « Verify carte » enregistré." and the format is listed with "À adapter : Marges 5 mm"; close with "Fermer".
- **New collection from a new design.** In "Nouveau design" fill "Nom du design", click the button "Nouvelle collection", fill "Nom de la nouvelle collection", click `getByRole('button', { name: 'Créer', exact: true })`: the collection select shows the new name and the design name is kept; "Annuler" and the collection is in the "Collections" list.
- **New collection.** `getByRole('button', { name: 'Nouvelle collection' })`; fill "Nom" `Verify collection` and "Description", click "Créer la collection". Toast "Collection « Verify collection » créée." and it appears in the "Collections" list.
- **Plan the collection release.** Click the collection in `getByRole('navigation', { name: 'Collections' })`; in its shelf (`getByRole('region', { name: 'Verify collection' })`) click "Planifier la sortie", `fillDate(getByRole('group', { name: 'Date de sortie' }), <today + 60 days>)`, `getByRole('button', { name: 'Planifier la sortie', exact: true })`. Toast "Sortie de « Verify collection » planifiée." and the timeline "Planning de sortie" shows "Sortie le …".
- **New design declined on a format.** In the shelf click "Ajouter un design"; fill "Nom du design" `Verify Alpha`, click the chip "Sticker brillant", type `Vert` then `Rouge` in "Nouvelle variante" (Enter after each), fill "Notes", "Commencer le design". Toast "Design « Verify Alpha » commencé." and the browser goes to `/designs/{id}` with the card "Sticker brillant" at "2 à adapter".
- **Plan a release for the design alone.** The page says "Sortie de la collection Verify collection"; click "Planifier ce design à part", date today + 50 days, "Planifier la sortie". Toast "Sortie de « Verify Alpha » planifiée." and the inherited line disappears.
- **Decline onto the new format.** `getByRole('button', { name: 'Verify carte', exact: true })`. Toast "Décliné en « Verify carte »." and an article "Verify carte" appears. In it click the pencil `getByRole('button', { name: /Modifier le produit/ })`, fill "Nom du produit" `Verify Alpha carte` and click "Enregistrer la déclinaison". Toast "Déclinaison « Verify carte » enregistrée."
- **Tick the adaptations.** In `getByRole('article', { name: 'Sticker brillant' })` click the checkboxes "Détourage" and "Contour de découpe", in `Verify carte` "Marges 5 mm"; each card shows "Prête".
- **Validate into products.** `getByRole('button', { name: "Sortir de l'atelier" })`, then in the alert dialog "Créer {n} produits" ("Sortir {nom} de l'atelier ?"). Toast "Sorti de l'atelier : 2 produits créés." and each card shows "Voir le produit".
- **Change the variants of the validated design.** In `getByRole('region', { name: 'Variantes' })` add `Bleu`, "Renommer Vert" to `Sapin`, "Archiver Rouge", "Retirer Bleu". Toasts "Variante « Bleu » ajoutée.", "Variante renommée en « Sapin ».", "Variante « Rouge » archivée.", "Variante « Bleu » retirée."
- **Release the collection.** Back on the shelf, "Ajouter un design" `Verify Beta` with the chip "Sticker mat"; on its page tick "Détourage", "Contour de découpe", "Contraste renforcé". On the shelf click `getByRole('button', { name: "Sortir la collection de l'atelier" })` and "Sortir 1 design". Toast "Collection « Verify collection » sortie de l'atelier : 1 produit créé."
- **Proof.** Screenshots saved by the script, in order: `designs-page`, `format-filled`, `format-saved`, `collection-filled`, `collection-saved`, `collection-release-filled`, `collection-release-saved`, `new-design-Verify Alpha-filled`, `new-design-Verify Alpha-saved`, `design-release-filled`, `design-release-saved`, `rendition-filled`, `rendition-saved`, `adaptations-ticked`, `design-validated`, `variants-renamed-archived`, `variant-removed`, `new-design-Verify Beta-filled`, `new-design-Verify Beta-saved`, `beta-ticked`, `collection-ready`, `collection-validated`. Then, each returning the expected rows:
  - `verify sql "select name, description from design_collection where name = 'Verify collection'"` returns `Verify collection|Collection de vérification`.
  - `verify sql "select g.name, g.selling_price_cents, g.adaptations::text from format g where g.name = 'Verify carte'"` returns `Verify carte|300|["Marges 5 mm"]`.
  - `verify sql "select name, status from design where name like 'Verify%' order by name"` returns `Verify Alpha|validated` and `Verify Beta|validated`.
  - `verify sql "select d.name, g.name, dc.product_name, dc.selling_price_cents, dc.product_id is not null from design_rendition dc join design d on d.id = dc.design_id join format g on g.id = dc.format_id where d.name like 'Verify%' order by 1, 2"` returns `Verify Alpha|Sticker brillant|Verify Alpha Sticker brillant|400|t` (two formats of one category, so the default name takes the format's), `Verify Alpha|Verify carte|Verify Alpha carte|300|t`, `Verify Beta|Sticker mat|Verify Beta|450|t`.
  - `verify sql "select p.name, p.selling_price_cents from product p where p.name like 'Verify%' order by p.name"` returns `Verify Alpha Sticker brillant|400`, `Verify Alpha carte|300`, `Verify Beta|450` (products created).
  - `verify sql "select name, variants::text, archived_variants::text from product where name like 'Verify Alpha%' order by name"` returns `["Sapin", "Rouge"]` as variants and `["Rouge"]` as archived on both products.
  - `verify sql "select coalesce(c.name, d.name), r.day from release_plan r left join design_collection c on c.id = r.collection_id left join design d on d.id = r.design_id where coalesce(c.name, d.name) like 'Verify%' order by 1"` returns `Verify Alpha|<today + 50 days>` and `Verify collection|<today + 60 days>` (the script prints both dates as `proof: release days`).

## Gotchas

- A collection on the workbench (a new one is) shows a dot named "Sur l'établi" before its name in the "Collections" list, so its button's name starts with "Sur l'établi": match the collection name unanchored.
- Fixtures: collection "Sous-bois" with designs "Lichen" (4 adaptations to do) and "Cèpe" (ready to validate), plus "Héron" without collection; formats "Tirage 15×15", "Sticker brillant", "Sticker mat". The recipe leaves them alone.
- Rendition checkboxes are disabled while a tick is being saved; the script clicks them one after another and waits for "Prête" at the end of each card.
- The "Formats" dialog closes with "Fermer", not Escape, and asks "Abandonner la saisie ?" while its form holds typed text.
- Not driven: format edit and delete, collection edit and delete, design edit and delete, "Retirer la déclinaison", the "Sur l'établi" switch, "Mis de côté", cancelling a release, and the search box (it sits in the table toolbar). No missing precondition; add them to the recipe when a change touches them.
- Layout check (not scripted): at 1440 the design page shows the renditions on the left and the release on the right, below 68.75rem (1100px) and at 390 the release goes under the renditions with no page scroll; the list's table scrolls inside its card at 390.
- Layout check (not scripted): On a design's page with a planned release, each step of the timeline sits in the side column, narrower than 40rem, so its checkbox and label share a row and its dates and pill stack under them (a grid of four columns in a wider container).
