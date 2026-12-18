# Supplier orders

Orders placed with suppliers (in euros or dollars). Unpacking the parcel checks each line and puts the received quantities in stock at the real cost, with discount and delivery shared out.

## Sub-features

- `list`: `/supplier-orders` "Commandes fournisseurs": table Commande, Fournisseur, Commandée le, Articles ("sur N commandés"), Total, Statut (Commandée, Reçue); "Réf. fournisseur {réf}".
- `filter`: toolbar "Filtrer par statut": "À réceptionner ({n})", "Reçues", "Toutes", with "{n} commandes fournisseur" on the right; a status that hides every order shows "Aucune commande fournisseur ne correspond aux filtres." with "Effacer les filtres".
- `suppliers`: button "Fournisseurs": list, add or edit a supplier (Nom and Contact on one row, "Délai de commande" with the aside "jours", Notes), "Ajouter le fournisseur".
- `new`: "Nouvelle commande" modal "Nouvelle commande fournisseur", three titled groups in this order (stacked the same way on a phone, same layout on edit): "Commande" (Fournisseur or "Nouveau fournisseur…" and Référence fournisseur on one row; Commandée le, with "Reçue le" beside it once received); "Produits commandés" (Devise (Euro, Dollar) first, with Taux de change, aside "€ pour 1 $", in dollars; then the picker above the lines: "Un produit" or "Tout un type" with variants, quantity only, no price; "Nouveau produit"; then per line a checkbox "Sélectionner …", Quantité, Reçu (received order), Prix total, « … l'unité » under the name, each field titled by a column header on desktop and by a label above it on a phone; ticking lines opens a selection bar floating at the bottom of the dialog, above the sticky "Annuler" / "Passer la commande" row and never over it or a focused field, with "Nouveau groupe", "Ajouter à Groupe N", "Retirer du groupe"; groups are framed groups "Groupe 1", "Groupe 2"… with "Défaire Groupe N" next to the title, and a footer "N lignes · M articles" with "Prix du groupe"; a group that does not add up turns red with "Les lignes font … : il manque … / … de trop"); "Frais et total" (Frais de livraison; the neutral segmented "Ajuster le total" (par une remise / par le total payé) with Remise globale or the paid total and "Remise déduite" right under it; Total payé, with its value in euros in dollars), then "Passer la commande".
- `discard-guard`: the edit modal of an order asks "Abandonner la saisie ?" before closing a modified form, and so does the merge dialog; the new-order modal never asks, its draft is kept (`draft`). The suppliers dialog asks while its form holds typed text; the edit modal also counts the "Par le total payé" total.
- `draft`: "Commande reprise là où vous l'aviez laissée." with "Repartir de zéro".
- `detail`: `/supplier-orders/{id}`: Fournisseur, Commandée le, Reçue le, Produits, Remise globale, Livraison, Total payé, Taux de change, Statut; lines Produit, Commandé, Reçu (blank until received), Prix, Remise and Frais (each only when the order has one; blank when the line has none), ison, Coût total, Coût unitaire, badges "prévu".
- `unpack`: "Déballer le colis": stepper "Ligne n sur N": "Tout est arrivé (n)" or "Quantité reçue" ("n en plus", "n en moins", "Conforme", "Rien reçu"), "Précédent", "Suivant", "Vérifier", then "Vérifier le déballage" (Produit, Reçu, Coût unitaire réel) and "Valider le déballage"; toast "Commande … déballée : la réserve est à jour."
- `edit`: "Modifier" (dialog "Modifier la commande fournisseur").
- `merge`: "Fusionner" ("Fusionner avec une autre commande", "Commande à fusionner").
- `delete`: "Supprimer" with confirmation, only before unpacking.

## How to get to it (user POV)

- Menu "Fournisseurs"; a reference link opens the detail; the planning's "Passer la commande" on a restock leads to ordering.
- "Déballer le colis" and "Supprimer" only on an order still "Commandée"; "Fusionner" is always shown; without another order of the same supplier and status its dialog says "Aucune autre commande de ce fournisseur avec le même statut."

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- The fixture holds one order to receive (supplier "Atelier Textile", four lines of "T-shirt Lichen", 6 units each at 63,00 €) and one received order of "Imprimerie du Lac"; their `CMF-` references carry a random suffix, so the recipe reads them from the page.
- Run `verify run .claude/skills/verify-mossytrunk/steps/supplier-orders.mjs` for the whole journey; the bullets below are its steps in order. It mutates data and unpacks the fixture order (single use): `verify reset` afterwards.

- **Filter.** Open `/supplier-orders`, click `getByRole('button', { name: 'Reçues' })`, `Toutes`, then `/^À réceptionner/`. Each chip lists its orders; the default chip shows only the order to receive.
- **Unpack.** Open the first `getByRole('row').getByRole('link', { name: /^CMF-/ })`, `getByRole('button', { name: 'Déballer le colis' })`, then four times `getByRole('button', { name: /^Tout est arrivé/ })` until "Vérifier le déballage", then `getByRole('button', { name: 'Valider le déballage' })`. Toast "Commande CMF-… déballée : la réserve est à jour." and the status becomes "Reçue".
- **Add a supplier.** Back on the list, `getByRole('button', { name: 'Fournisseurs' })`; in the dialog fill "Nom" `Verify Papeterie`, "Contact" `verify@papeterie.test`, "Délai de commande en jours" `7`, click "Ajouter le fournisseur". Toast "Fournisseur « Verify Papeterie » enregistré." and the supplier is listed with "Délai de commande : 7 jours"; close with "Fermer".
- **Create orders.** `getByRole('button', { name: 'Nouvelle commande' })` opens the modal "Nouvelle commande fournisseur". Choose the supplier `Verify Papeterie` (combobox "Fournisseur"), choose "Sticker Mousse" (combobox "Produit"), "Quantité commandée" `20`, "Ajouter", then the spinbutton inside `getByLabel('Prix total de Sticker Mousse', { exact: true })` `10`, "Frais de livraison" `2` then Tab, "Référence fournisseur" `VF-001`, "Passer la commande". Toast "Commande fournisseur passée." and the list shows "Réf. fournisseur VF-001". A second order `VF-002` holds "Sticker Fougère" 10 for 5 and "Sticker Mousse" 5 for 2.
- **Edit.** Open `VF-001` from the list ("Toutes" chip, row with the reference), `getByRole('button', { name: 'Modifier', exact: true })`; in "Modifier la commande fournisseur" set the spinbutton "Quantité de Sticker Mousse" to `25`, "Enregistrer". Toast "Commande CMF-… mise à jour." and the detail shows 25.
- **Merge.** On `VF-001`, `getByRole('button', { name: 'Fusionner', exact: true })`, in "Fusionner avec une autre commande" choose the only radio (`VF-002`), click "Fusionner les commandes" inside the dialog. Toast "Commande CMF-… fusionnée dans CMF-…." and the table shows "Sticker Mousse" 30 and "Sticker Fougère" 10.
- **Delete.** Create a third order `VF-003` ("Sticker Champignon" 3 for 1,50), open it, `getByRole('button', { name: 'Supprimer', exact: true })`, alert dialog "Supprimer {référence} ?" and its danger button "Supprimer la commande". Toast "Commande CMF-… supprimée." and the list returns without it.
- **Proof.** Screenshots saved by the script, in order: `to-receive`, `filter-received`, `filter-all`, `unpack-review`, `unpack-saved`, `supplier-filled`, `supplier-saved`, `new-order-VF-001-filled`, `new-order-VF-001-saved`, `new-order-VF-002-filled`, `new-order-VF-002-saved`, `order-detail`, `order-edit-filled`, `order-edit-saved`, `merge-filled`, `merge-saved`, `new-order-VF-003-filled`, `new-order-VF-003-saved`, `delete-before`, `delete-after`. Then, each returning the expected rows:
  - `verify sql "select o.status, i.variant, l.quantity, l.total_cost_cents from supplier_order o join stock_lot l on l.source_id = o.id join stock_item i on i.id = l.item_id order by o.received_at desc nulls last, i.variant limit 4"` returns the four unpacked sizes: `received`, 6 units each at 6300 (unpack).
  - `verify sql "select name, contact, lead_days from supplier where name = 'Verify Papeterie'"` returns `Verify Papeterie|verify@papeterie.test|7`.
  - `verify sql "select l.label, l.ordered_quantity, l.total_price_cents from supplier_order_line l join supplier_order o on o.id = l.order_id where o.supplier_reference like 'VF-001%' order by l.label"` returns `Sticker Fougère|10|500` and `Sticker Mousse|30|1200` (create, edit, merge: 25 + 5 units, 1000 + 200).
  - `verify sql "select o.supplier_reference, o.status, o.delivery_fees_cents, o.currency from supplier_order o join supplier s on s.id = o.supplier_id where s.name = 'Verify Papeterie' order by 1"` returns only `VF-001, VF-002|ordered|200|EUR`: the merge keeps the order it was opened from and appends the absorbed order's reference to it and `VF-003` deleted.

## Gotchas

- Single use: after unpacking, `verify reset` restores the fixture (new random reference).
- Unpacking cannot be undone from the UI ("La commande ne pourra plus être supprimée").
- Merge only lists orders of the same supplier and status: the recipe unpacks the fixture order first and uses its own supplier, so `VF-002` is the only candidate.
- Closing the edit modal or the merge dialog after a change asks "Abandonner la saisie ?"; the recipe leaves both through their save. The "Fournisseurs" dialog closes with "Fermer", not Escape.
- Not driven: orders in dollars (the "Devise" and "Taux de change" fields), "Tout un type" lines and price groups (the checkbox flow, "Nouveau groupe", "Prix du groupe", "Défaire Groupe N"; `supplier-orders.spec.js` drives them), "Nouveau produit" from the modal, "Par le total payé", the restock links from the planning ("Passer la commande"), and the edit of a received order (its "Reçu" quantities). They need no precondition the fixtures lack; add them to the recipe when a change touches them.
