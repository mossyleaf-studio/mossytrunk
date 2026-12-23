# Commissions

Custom work: customers (private persons or businesses, with the legal details quotes and invoices need) and their commissions.

## Sub-features

- `commissions`: `/commissions` "Commissions", card "Commissions": chips "Toutes", "À payer (n)", "Payées" (kept in `?status=`), count and total of what is listed, table Date, Client, Intitulé (link to the commission), Total, Paiement ("À payer" or "Payée"); empty "Aucune commission.".
- `new-commission`: "Nouvelle commission" (large dialog): Client (with "Nouveau client": name and kind created in place, nothing typed is lost), Intitulé, Date (today), Note, lines Désignation, Quantité, Prix unitaire, Détails (a bullet per line of text on the documents), their totals following as typed, "Ajouter une ligne", trash per line. "Ajouter la commission", toast "Commission « … » ajoutée.".
- `commission`: `/commissions/{id}`: back link "Commissions", title, badge, client, date, paid day, note, lines with their total. "Modifier" (dialog "Modifier la commission"); unpaid and without issued invoice: "Supprimer" (confirmed) and "Marquer comme payée" (dialog with "Jour du paiement", today by default); paid: "Annuler le paiement" (confirmed), no "Supprimer".
- `documents`: on `/commissions/{id}`, card "Documents": rows "Devis" and "Facture", each "Aucun fichier" with "Joindre un devis" / "Joindre une facture" (file picker, PDF only, 5 MB at most, toast "Devis joint." / "Facture jointe."), or "PDF joint" with "Télécharger le devis" / "la facture", "Remplacer le devis" (confirmed, then file picker, "Devis remplacé.") and "Supprimer le devis" (confirmed, "Devis supprimé."). A wrong file is refused in a toast ("Seul un fichier PDF peut être joint.", "Le fichier est trop volumineux : 5 Mo au maximum.").
- `generate`: on the same card, "Générer le devis" (confirmed only when a quote is there, toast "Devis généré.") and "Générer la facture" (always confirmed, toast "Facture générée."). Under "Facture", the issued invoices, newest first: "Facture n° N" (4 digits, "0001"), date, "remplace la n° M", "Télécharger la facture n° N". With one issued the button becomes "Remplacer la facture émise" (gone once paid). A missing detail, template or converter is named in a toast. The templates and seller details are set in `settings.md`.
- `list`: `/commissions`, card "Clients": table Nom (contact name under it), Type, E-mail, Téléphone, edit and delete icons, paginated above 20; empty "Aucun client.".
- `add`: "Ajouter un client": Type (Particulier, Entreprise), "Nom complet" or "Raison sociale" (the only required field), E-mail, Téléphone, "Adresse de facturation" (Rue, Code postal, Ville, Pays); a business adds "Nom du contact", SIRET (14 digits, spaces accepted) and "Numéro de TVA". Toast "Client « … » ajouté.".
- `edit`: pencil, dialog "Modifier le client" (described by the name). Saving as a private person drops the business fields.
- `delete`: trash, "Supprimer le client", toast "Client « … » supprimé."; a customer with a commission is refused ("Ce client a des commissions : il ne peut pas être supprimé.").

## How to get to it (user POV)

- Menu "Ventes" › "Commissions"; a commission: its title in the list.

## Driving it with verify

Preconditions: stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`. Fixtures: "Camille Roux", "Librairie La Clairière" (business), "Noa Bernard" (name only), one commission each: "Portrait de famille" (paid), "Affiches de la rentrée", "Carte de vœux".

- **Generation.** The same journey then fills "Paramètres › Devis et factures" (example template for both kinds, previewed), generates a quote and an invoice for "Portrait de famille", undoes its payment, replaces the invoice and downloads the first one (shots `template-preview`, `settings-documents`, `commission-generated`, `commission-replaced`). `verify up` starts the real converter (`gotenberg`). `verify sql "select kind, number, replaces_number, length(content) from commission_document order by kind, number"` then lists the quote 1 and the invoices 1 and 2, the second replacing 1.
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/commissions.mjs` opens both lists, adds a commission with a new business customer "Verify Atelier" (a wrong SIRET is tried first on a customer of its own, refused on the field), is refused a text file as quote, attaches, replaces and removes a quote, leaves an invoice attached, marks it paid on 31/12/2025, is refused when deleting the customer, undoes the payment, deletes the commission then the customer, and checks each screen at 390, 1280 and 1440 px (`commissions-list`, `customer-siret-refused`, `customer-edit`, `commission-new`, `commission-detail`, `commission-documents`, `commission-document-replace`, `commission-payment`, `commission-paid`, `customer-delete-confirm`). `verify sql "select name, kind, siret from customer order by name"` lists the three fixture customers afterwards and `verify sql "select title, paid_on from commission order by date"` the three fixture commissions; the invoice left attached goes with its commission (only the generated rows of the next point remain).
