# Designs (Créations)

Designs are drafted in collections, declined onto templates (gabarits: a print format, a sticker finish), then released from the workshop, which creates products.

## Sub-features

- `page`: `/designs` "Créations": band "Sur l'établi" with a card per design in progress (progress "Adaptations de {nom}", "Prêt à valider"), left list "Collections" with "Toutes les créations" and "Sans collection", search "Rechercher un design, une collection, un gabarit".
- `status-filter`: "Statut des designs": "En cours", "Sortis de l'atelier", "Tous".
- `shelf`: a collection's designs with status, "Mis de côté", "Pas encore décliné", "Sorti de l'atelier le …"; switch "Sur l'établi"; "Ajouter un design".
- `gabarits`: button "Gabarits": list, add or edit (Nom "Tirage 15×15, Sticker mat…", Type, Prix de vente, Variantes proposées, "Adaptations à faire" such as "Fond perdu 3 mm"), delete.
- `new-collection`: "Nouvelle collection" (Nom, Description); edit; delete ("Supprimer la collection {nom}").
- `new-design`: "Nouveau design" (Nom du design, Collection, Décliner sur, Notes), "Commencer le design".
- `release-collection`: "Sortir la collection de l'atelier" then "Valider": creates the products of its designs in progress.
- `release-plan`: "Planifier la sortie" (Moment de la sortie: "Une date" or "Un événement", Étapes: add, move, remove, "Par design", "Attente"), "Planifier"; timeline "Sortie le …" with edit and cancel.
- `design-detail`: `/designs/{id}`: "Modifier", "Supprimer", "Sortir de l'atelier" / "Créer les produits" / "Créer les nouveaux produits"; "Décliner sur" buttons per gabarit; one card per declination with its checklist "Adaptations {gabarit}", "Variantes", "Nom du produit", "Prix de vente", "Enregistrer la déclinaison", "Voir le produit", "Retirer la déclinaison"; "Prête" / "N à adapter".
- `design-plan`: the design's own release plan, or "Sortie de la collection {nom}" with "Planifier ce design à part".

## How to get to it (user POV)

- Menu "Créations"; a design card or row; a product's "Créer son design"; the planning's release timelines.
- "Créer les produits" needs every declination ready; "Décliner sur" needs templates.

## Driving it with verify

- `discard-guard`: the "Gabarits" dialog asks "Abandonner la saisie ?" while its form holds typed text.
- Handles: heading "Créations", buttons "Gabarits", "Nouvelle collection", "Nouveau design", dialog names above.
- Tour: the page, the "Gabarits" dialog (closes with "Fermer", not Escape), "Nouvelle collection", "Nouveau design"; the first design's detail ("Décliner sur" or "Décliné sur tous les gabarits", dialog "Modifier le design", "Planifier ce design à part" release plan dialog).
- Stored: `verify sql "select name, status from design where workspace_id = (select id from workspace where name = 'Atelier Mousse') order by name"`.

## Gotchas

- Fixtures: collection "Sous-bois" with designs "Lichen" (4 adaptations to do) and "Cèpe" (ready to validate), plus "Héron" without collection; templates "Tirage 15×15", "Sticker brillant", "Sticker mat".
- Not driven to the end: creating or releasing designs, declinations, gabarit saves, planning a release.
