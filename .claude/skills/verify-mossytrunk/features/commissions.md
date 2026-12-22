# Commissions

Customers of custom work, private persons or businesses, with the legal details quotes and invoices need.

## Sub-features

- `list`: `/commissions` "Commissions", card "Clients": table Nom (contact name under it), Type, E-mail, Téléphone, edit and delete icons, paginated above 20; empty "Aucun client.".
- `add`: "Ajouter un client": Type (Particulier, Entreprise), "Nom complet" or "Raison sociale" (the only required field), E-mail, Téléphone, "Adresse de facturation" (Rue, Code postal, Ville, Pays); a business adds "Nom du contact", SIRET (14 digits, spaces accepted) and "Numéro de TVA". Toast "Client « … » ajouté.".
- `edit`: pencil, dialog "Modifier le client" (described by the name). Saving as a private person drops the business fields.
- `delete`: trash, "Supprimer le client", toast "Client « … » supprimé.".

## How to get to it (user POV)

- Menu "Ventes" › "Commissions".

## Driving it with verify

Preconditions: stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`. Fixtures: "Camille Roux", "Librairie La Clairière" (business), "Noa Bernard" (name only).

- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/commissions.mjs` opens the list, adds the business "Verify Atelier" (a wrong SIRET first, refused on the field), turns it into a private person, then deletes it, and checks each screen at 390, 1280 and 1440 px (`customers-list`, `customer-siret-refused`, `customer-edit`, `customer-delete-confirm`). `verify sql "select name, kind, siret from customer order by name"` lists the three fixture customers afterwards.
