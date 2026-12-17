# Orders

Sales recorded as orders, usually attached to a market or fair. Each order records its totals, discounts and margin when written. An import charged above its lines shows its surplus as « {label} (supplément) » with a + sign.

## Sub-features

- `list`: `/orders` grouped by day with the event or "Boutique {source}" or "Hors événement"; columns Référence, Heure, Articles, Remises (an import charged above its lines shows its surplus there as "+ 6,00 €"), Total, Bénéfice réel, Paiement, Source; 20 per page with pagination; "{n} commandes".
- `load-failed`: when the orders (or products, supplier orders) list fails to load, a red notice "Impossible de charger la liste." with the reason and a "Réessayer" button replaces the table, never "Aucune commande.".
- `filter-event`: select "Événement" ("Tous" or one event).
- `filter-search`: box "Rechercher une commande" (N° de commande, date, heure…) and select "Tous les canaux".
- `filter-unassigned`: link "{n} commandes avec un article sans produit".
- `badges`: "Remboursée", "Annulée"; warning icons for an item to link or "Coût d'achat inconnu".
- `import`: button "Importer les ventes" (one per ready connected service); "Compléter les coûts d'achat".
- `link-notice`: notice "{n} article Etsy à associer à vos produits" with "Associer les articles" (goes to Paramètres).
- `new`: button "Nouvelle commande" opens the drawer: Date, Canal de vente, Événement ("Choisir un événement", "Aucun événement à cette date." with "Créer un événement"), Articles (product search "Rechercher un produit…", Variante, Quantité, "Ajouter"), Remises manuelles (chips such as "Cadeau"), Commentaire, running Sous-total and Total, "Enregistrer la commande".
- `discard-guard`: with an item, a manual discount, a note or another date typed, Esc, a click on the list behind or "Fermer" opens "Abandonner la saisie ?"; an untouched drawer closes at once; the same guard covers every order dialog (postage, comment, supply, split, identify, discount, merge).
- `selection`: ticking rows shows "{n} commandes sélectionnées" with "Recalculer les frais du canal", "Ajouter une fourniture", "Supprimer la sélection" (confirm "Supprimer {n} commandes ?").
- `detail`: `/orders/{id}` "Commande {référence}": back link, badge, event link, canal, source, payment, "importée depuis {source}".
- `detail-items`: card "Articles" (Produit, Qté, Prix unitaire, Total) with icons "Choisir le produit" and "Répartir en plusieurs produits".
- `identify`: dialog "Choisir le produit" for a sale typed on the terminal without a product, button "Associer".
- `split`: dialog "Répartir en plusieurs produits" (Montant payé, Valeur des produits, Remise ajoutée), "Répartir".
- `amount`: card "Montant": Sous-total, remises (each with a remove icon), Frais de port, Total, "Ajouter une remise" (dialog: Remise, "Appliquer").
- `supplies`: card "Fournitures" with "Ajouter une fourniture" (Fourniture, Variante, Quantité, "Une autre fourniture") and remove.
- `margin`: card "Marge": Encaissé, Coût d'achat, Marge brute, Affranchissement with pencil (dialog "Affranchissement").
- `comment`: card "Commentaire" with pencil (dialog, "Aucun commentaire.").
- `merge`: button "Fusionner avec…" (dialog "Fusionner deux commandes": "Commande à fusionner", "Fusionner").
- `refund`: button "Rembourser" then "Confirmer le remboursement": items return to stock, badge "Remboursée".
- `delete`: "Supprimer la commande" then "Confirmer la suppression".

## How to get to it (user POV)

- Menu "Commandes"; the drawer from "Nouvelle commande"; a reference link opens the detail; an event page's "Voir les commandes" goes to `/orders?event=<id>`.
- Detail buttons exist only in the states that allow them: "Rembourser" not on an already refunded order; "Fusionner avec…" is hidden on a refunded order and its dialog only offers orders of the same event, source and channel; "Canal de vente" shows with several channels, "Remises manuelles" with manual rules, "Compléter les coûts d'achat" when costs are missing; supply actions need a canal offering supplies.
- "Importer les ventes" needs a connected service (Paramètres); the link notice needs unlinked service items.

## Driving it with verify

- `steps/place-order.mjs` places 2 x Sticker Brume at 19:30 on the day of "Marché des créateurs" and prints the toast "Commande CMD-… enregistrée."; stored: `verify sql "select reference, subtotal_cents, total_cents, cost_of_goods_cents from \"order\" where reference = '<ref>'"` (2400, 2400, 200 on a fresh fixture).
- Handles: button "Nouvelle commande", dialog "Nouvelle commande", combobox "Produit", spinbutton "Quantité", `data-test` `order-total`, `toast`.
- Tour: the list ("Événement" dropdown, search box), "Nouvelle commande", a ticked row ("1 commande sélectionnée" with "Recalculer les frais du canal", "Ajouter une fourniture", "Supprimer la sélection"), then the first order's detail (headings "Articles", "Montant", "Marge", "Fournitures", "Commentaire"; dialogs merge, add discount, postage, comment; "Rembourser" up to its confirm button). Nothing is confirmed.

## Gotchas

- The event select offers only the signed-in workspace's events that cover the chosen date; "Marché des créateurs" is 12 days ago in the fixture.
- Fixture orders show warning triangles for unknown buying cost.
- Not driven to the end: refund, delete, merge, identify, split, supplies, postage, comment, discount grant, recompute, imports.
