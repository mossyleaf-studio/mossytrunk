# Supplier orders

Orders placed with suppliers (in euros or dollars). Unpacking the parcel checks each line and puts the received quantities in stock at the real cost, with discount and delivery shared out.

## Sub-features

- `list`: `/supplier-orders` "Commandes fournisseurs": table Commande, Fournisseur, Commandée le, Articles ("sur N commandés"), Total, Statut (Commandée, Reçue); "Réf. fournisseur {réf}".
- `filter`: "Filtrer par statut": "À réceptionner ({n})", "Reçues", "Toutes".
- `suppliers`: button "Fournisseurs": list, add or edit a supplier (Nom, Contact, Notes, "Délai de commande (jours)"), "Ajouter le fournisseur".
- `new`: "Nouvelle commande" drawer "Nouvelle commande fournisseur": Fournisseur (or "Nouveau fournisseur…"), Commandée le, Devise (Euro, Dollar with Taux de change), Produits commandés (product picker, Quantité, Prix total, Coût unitaire), "Un produit" or "Tout un type" with variants, "Nouveau produit", Remise et livraison (Remise globale, Frais de livraison, "Ajuster le total": par une remise / par le total payé), Référence fournisseur, Reçu, "Passer la commande".
- `discard-guard`: the edit drawer of an order asks "Abandonner la saisie ?" before closing a modified form, and so does the merge dialog; the new-order drawer never asks, its draft is kept (`draft`). The suppliers dialog asks while its form holds typed text; the edit drawer also counts the "Par le total payé" total.
- `draft`: "Commande reprise là où vous l'aviez laissée." with "Repartir de zéro".
- `detail`: `/supplier-orders/{id}`: Fournisseur, Commandée le, Reçue le, Produits, Remise globale, Livraison, Total payé, Taux de change, Statut; lines Produit, Commandé, Reçu, Prix, Remise / livraison, Coût total, Coût unitaire, badges "prévu".
- `unpack`: "Déballer le colis": stepper "Ligne n sur N": "Tout est arrivé (n)" or "Quantité reçue" ("n en plus", "n en moins", "Conforme", "Rien reçu"), "Précédent", "Suivant", "Vérifier", then "Vérifier le déballage" (Produit, Reçu, Coût unitaire réel) and "Valider le déballage"; toast "Commande … déballée : la réserve est à jour."
- `edit`: "Modifier" (dialog "Modifier la commande fournisseur").
- `merge`: "Fusionner" ("Fusionner avec une autre commande", "Commande à fusionner").
- `delete`: "Supprimer" with confirmation, only before unpacking.

## How to get to it (user POV)

- Menu "Fournisseurs"; a reference link opens the detail; the planning's "Passer la commande" on a restock leads to ordering.
- "Déballer le colis" and "Supprimer" only on an order still "Commandée"; "Fusionner" is always shown; without another order of the same supplier and status its dialog says "Aucune autre commande de ce fournisseur avec le même statut."

## Driving it with verify

- `steps/unpack-supplier-order.mjs` unpacks the first order to receive (all four lines of T-shirt Lichen); stored: `verify sql "select o.status, i.variant, l.quantity, l.total_cost_cents from supplier_order o join stock_lot l on l.source_id = o.id join stock_item i on i.id = l.item_id order by o.received_at desc nulls last, i.variant limit 4"` (received, 6 units each at 6300).
- Handles: heading "Commandes fournisseurs", `getByRole('row').getByRole('link', { name: /^CMF-/ })`, buttons by the labels above.
- Tour: list, the three filters, the new-order drawer, the "Fournisseurs" dialog (closes with "Fermer", not Escape), the detail of the order to receive (heading is the "CMF-…" reference; buttons "Supprimer", "Fusionner", "Modifier", "Déballer le colis"), "Modifier la commande fournisseur" dialog, and the unpack stepper up to "Ligne 1 sur N" (then leaves without validating).

## Gotchas

- Single use: after unpacking, `verify reset` restores the fixture (new random reference).
- Unpacking cannot be undone from the UI ("La commande ne pourra plus être supprimée").
- Not driven to the end: placing, editing, merging, deleting, the supplier form.
