# Commissions

Custom work: customers (private persons or businesses, with the legal details quotes and invoices need) and their commissions.

## Sub-features

- `commissions`: `/commissions` "Commissions", card "Commissions": chips "Toutes", "À payer (n)", "Payées" (kept in `?status=`), count and total of what is listed, table Date, Client, Intitulé (link to the commission), Total, Paiement ("À payer" or "Payée"); empty "Aucune commission.".
- `new-commission`: "Nouvelle commission" (large dialog): Client (with "Nouveau client": name and kind created in place, nothing typed is lost), Intitulé, Date (today), Note, lines Désignation, Quantité, Prix unitaire, their totals following as typed, "Ajouter une ligne", trash per line. "Ajouter la commission", toast "Commission « … » ajoutée.".
- `commission`: `/commissions/{id}`: back link "Commissions", title, badge, client, date, paid day, note, lines with their total. "Modifier" (dialog "Modifier la commission"); unpaid: "Supprimer" (confirmed) and "Marquer comme payée" (dialog with "Jour du paiement", today by default); paid: "Annuler le paiement" (confirmed), no "Supprimer".
- `list`: `/commissions`, card "Clients": table Nom (contact name under it), Type, E-mail, Téléphone, edit and delete icons, paginated above 20; empty "Aucun client.".
- `add`: "Ajouter un client": Type (Particulier, Entreprise), "Nom complet" or "Raison sociale" (the only required field), E-mail, Téléphone, "Adresse de facturation" (Rue, Code postal, Ville, Pays); a business adds "Nom du contact", SIRET (14 digits, spaces accepted) and "Numéro de TVA". Toast "Client « … » ajouté.".
- `edit`: pencil, dialog "Modifier le client" (described by the name). Saving as a private person drops the business fields.
- `delete`: trash, "Supprimer le client", toast "Client « … » supprimé."; a customer with a commission is refused ("Ce client a des commissions : il ne peut pas être supprimé.").

## How to get to it (user POV)

- Menu "Ventes" › "Commissions"; a commission: its title in the list.

## Driving it with verify

Preconditions: stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`. Fixtures: "Camille Roux", "Librairie La Clairière" (business), "Noa Bernard" (name only), one commission each: "Portrait de famille" (paid), "Affiches de la rentrée", "Carte de vœux".

- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/commissions.mjs` opens both lists, adds a commission with a new business customer "Verify Atelier" (a wrong SIRET is tried first on a customer of its own, refused on the field), marks it paid on 31/12/2025, is refused when deleting the customer, undoes the payment, deletes the commission then the customer, and checks each screen at 390, 1280 and 1440 px (`commissions-list`, `customer-siret-refused`, `customer-edit`, `commission-new`, `commission-detail`, `commission-payment`, `commission-paid`, `customer-delete-confirm`). `verify sql "select name, kind, siret from customer order by name"` lists the three fixture customers afterwards and `verify sql "select title, paid_on from commission order by date"` the three fixture commissions.
