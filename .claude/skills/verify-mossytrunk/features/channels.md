# Sales channels

Where products are sold (a market stall, an online shop, direct sales), each with its own prices, per-order costs and the supplies it offers. One channel is the main one; its prices are the product prices.

## Sub-features

- `list`: `/channels` "Canaux de vente": name link, kind badge (Marché, En ligne, Vente directe), "Canal principal" badge, "Lié à {service}" or "Lié à aucun service", costs summary "Frais : …", edit and delete icons.
- `add`: "Ajouter un canal": Nom ("Boutique Etsy"), Type cards (Marché: orders always have an event; En ligne; Vente directe), Service lié; toast "Canal « … » ajouté."
- `edit-main`: editing the main channel "Marchés": the Type cards are disabled with the hint "Le canal principal reste un marché." (the API answers 422 to another kind).
- `detail`: `/channels/{id}`: "Réglages" (Type, Service lié), "Modifier", "Supprimer {nom}" (not on the main channel).
- `costs`: card "Frais par commande": "Ajouter un frais" (Nom "Commission Etsy", Montant "€ par commande" or "% de la commande"), edit, delete; empty "Aucun frais."
- `supplies`: card "Fournitures": chips of the supplies offered on this channel (they can be added to its orders).
- `prices`: card "Prix": search "Rechercher un produit", table Produit, Prix {principal} (not on the main channel), Prix {canal} ("Suit le prix …"), edit pencil (dialog "Prix de {nom} sur {canal}", "Suivre le prix …").
- `prices-batch`: button "Modifier les prix affichés" (dialog "Modifier les prix de {canal}", on the products the search shows): new price fixed, derived from another price with an adjustment in % or €, or follow the main price; preview; "Appliquer à n produits".
- `main`: on the main channel the card says its prices are the product prices.

## How to get to it (user POV)

- Menu "Canaux de vente"; a channel's name; the new-order drawer's "Canal de vente" select; Paramètres services link a channel to a service.
- Delete is hidden on the main channel.

## Driving it with verify

- Handles: heading "Canaux de vente", button "Ajouter un canal", dialog titles above.
- Tour: the list, the add dialog, the "Marchés" detail (headings "Frais par commande", "Fournitures", "Prix"; dialogs "Modifier {canal}", "Ajouter un frais", "Modifier les prix de {canal}", a price pencil), each closed.
- Stored: `verify sql "select name, kind, main from sales_channel where workspace_id = (select id from workspace where name = 'Atelier Mousse') order by name"`.

## Gotchas

- Fixture channels: "Marchés" (main), "Boutique Etsy", "Site web" (only the last two can be edited or deleted).
- Not driven to the end: add, edit, delete, costs, supplies toggles, price saves.
