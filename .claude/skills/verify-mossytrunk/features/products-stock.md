# Products and stock

The catalogue (articles and supplies), product types with variants, per-product stock lots in FIFO order, prices per channel and the history of prices.

## Sub-features

- `list`: `/products`: switch "Articles" / "Fournitures", table Nom, Type, Collection, Variantes, Réserve, Coût, Vente, Marge, "Ventes {année}"; "Tout sélectionner"; paging 20/50/100; stock badges "Négatif", "Stock bas", "Stock vide", "Unique".
- `filters`: search "Rechercher un produit", type chips ("Tous", one per type) "Filtrer par type", "Filtrer par variante", counters "{n} produits en stock bas", "{n} produits sans coût d'achat", "{n} archivés"; filters live in the address (`?search=`, `?stock=low`, `?purchase-price=missing`).
- `stock-value`: line "Stock à vendre" for the shown products (Articles en stock, Chiffre d'affaires potentiel, URSSAF estimée, Coût du stock restant, Revenu potentiel).
- `new-product`: "Nouveau produit" (Nature Article/Fourniture, Type, Nom, Prix de vente, Variantes, "Référence et stock": Référence, Prix d'achat, "Alerte stock bas", prix par canal), "Ajouter le produit"; label preview "Aperçu de l'étiquette".
- `new-supply`: "Nouvelle fourniture" for kind Fourniture (no price, never sold).
- `types`: "Types de produit": list, "Ajouter un type" (Nom, Couleur from 12 colours + custom, Variantes with up, down, rename, remove, archive, "Code et affichage": Code, "Préfixer le nom des produits"), edit, archive, delete; "Types archivés".
- `type-on-the-fly`: "＋ Créer un type…" in the product form.
- `restock`: row action "Réapprovisionner {nom}": Variante, Quantité reçue, Total payé, Coût unitaire, "Ajouter au stock"; toast "{n} unités ajoutées au stock de « … »."
- `history`: row action "Historique de la réserve de {nom}": lots from oldest to newest with Date, Origine (Achat, Commande fournisseur, Inventaire, Retour de commande), Reçus, Restants, Coût unitaire; bar "Vendu en premier" to "Reçu en dernier".
- `edit`: row action "Modifier {nom}" (same form).
- `archive`: "Archiver {nom}" / "Désarchiver {nom}": a product leaves the sale lists; "Type archivé" tag.
- `delete`: "Supprimer {nom}" with confirmation; past orders keep their lines.
- `move-variant`: "Déplacer une variante de {nom}" (Variante, Destination Nouveau produit / Produit existant, Nom du produit, Dans la variante, "Déplacer"); "Faire de {nom} une variante".
- `selection`: ticking rows: "{n} produits sélectionnés", "Modifier la sélection" (type, variants to add or remove, low-stock alert, channel price "Prix à partir du"), "Supprimer la sélection".
- `export`: "Exporter pour {service}" downloads the catalogue CSV (only for connected services that support it).
- `detail`: `/products/{id}`: "Modifier", "Réapprovisionner"; facts Référence, Type, Variantes, Prix de vente, Coût unitaire du stock ("Jamais acheté"), Marge, En réserve, Vendus ("N en {année} (M au total)"), potential turnover.
- `detail-stock`: card "Réserve" (lots) and "Mouvements" (Date, Mouvement: Vente, "Inventaire (surplus)", "Inventaire (manquant)", Utilisée pour une commande, Variante, Quantité, Coût).
- `prices`: card "Prix {canal principal}" (the price history): current price "depuis le …", pencil "Modifier le prix du {date}" opens an inline form (Prix, "Depuis le", "Enregistrer", "Annuler"; current price: "Corriger le prix actuel ne crée pas de nouvelle ligne."); "Ajouter un prix passé" opens the same fields with "Ajouter le prix"; "Supprimer le prix du {date}" with confirmation (toast "Prix supprimé de l'historique."), only when the history holds more than one price (no fixture product does: add a past price first, e.g. on "Sticker Mousse"); each other channel's price is in the facts row with a pencil "Modifier le prix {canal}".
- `design`: card "Design": button "Créer son design" opens an inline form ("Gabarit de ce produit", "Créer le design", "Annuler"); "Rattacher à un design" for an existing one; link to the design once attached.

## How to get to it (user POV)

- Menu "Produits"; a row's name opens the detail; row action icons carry their label as accessible name; the dashboard warnings link to filtered lists; Paramètres › services "Éléments" can create or link products.
- "Exporter pour…" needs a connected service with catalogue export; "Faire de {nom} une variante" only for a product without variants.
- "Créer son design" appears on a product without design and needs at least one template (Créations › Gabarits).

## Driving it with verify

- `steps/restock-product.mjs` adds 5 units paid 15 € to "Sticker Brume" and prints the toast; stored: `verify sql "select i.on_hand, l.quantity, l.total_cost_cents, l.origin from stock_lot l join stock_item i on i.id = l.item_id join product p on p.id = i.product_id where p.reference = 'STI-BRUME' order by l.received_at desc limit 1"` (quantity 5, 1500, purchase).
- Handles: heading "Produits", search `/products?search=Brume`, button names `Réapprovisionner Sticker Brume`, `Modifier …`, dialog names equal to the action; quantity and total are spinbuttons.
- Tour: the list, the "Fournitures" tab and its "Nouvelle fourniture" dialog, "Nouveau produit", row dialogs for "Sticker Brume" (restock, stock history, edit), "Print Forêt" (move a variant), "Pin's Escargot" (make a variant), the batch dialog on a ticked row, the "Types de produit" dialog; then the "Sticker Brume" detail (headings "Réserve", "Mouvements", restock dialog, both inline price forms, the inline design form).
- The "Types de produit" dialog closes with its "Fermer" button, not Escape.
- `discard-guard`: a typed name or variant in the type form, then Esc or "Fermer", opens "Abandonner la saisie ?"; the type list closes at once.

## Gotchas

- Database name of a product is "Brume"; "Sticker" is its type, shown in every label.
- Single products (no variants, like "Sticker Brume") offer "Faire de … une variante"; only products with variants ("Print Forêt") offer "Déplacer une variante de …".
- The fixture has 2 products in low stock and 2 without a buying cost: the list counters show them.
- Not driven to the end: create, edit, archive, delete, batch edit, move variant, type edits, price history edits, export.
