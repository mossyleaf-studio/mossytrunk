# Discounts

Rules that lower the price of an order: automatic ones apply to orders that meet their conditions; manual ones are chosen by hand on an order.

## Sub-features

- `load-failed`: when the rules fail to load, a red notice "Impossible de charger la liste." with the reason and a "Réessayer" button replaces both cards.
- `list`: `/discounts` "Remises": cards "En cours et à venir" and "Passées", each rule with its status (En cours, À venir, Expirée), period ("Du … au …", "À partir du …", "Jusqu'au …", "Dès maintenant, sans fin"), "Prix normal", "Économie client".
- `new`: "Nouvelle remise" dialog: Nom ("2 prints et 1 sticker pour 15 €"), Application (switch "Remise manuelle": "Appliquée automatiquement" or "Choisie à la main"), Conditions (hidden for a manual rule), Action, Période (collapsible); "Créer la remise".
- `conditions`: "Ajouter une condition": quantity and a target (a Type or a Produit with Variante and Collection); "ou" alternatives with "Ajouter un produit ou un type"; "Retirer la condition n".
- `action`: Type d'action: "Prix fixe" (Prix), "Remise en €" (Montant), "Remise en %" (Pourcentage); live "Prix client … au lieu de …"; for manual rules "Prix de la commande".
- `period`: "Début" and "Fin" ("Dès maintenant, sans fin").
- `toggle`: a switch next to the status, tooltip "Lancer : la remise commence aujourd'hui" / "Arrêter : dernier jour de la remise fixé à hier"; an expired rule has no switch, only "Expirée".
- `edit`: "Modifier {nom}" dialog "Modifier la remise".
- `delete`: "Supprimer {nom}" with confirmation.
- `manual-use`: a manual rule shows as a chip under "Remises manuelles" in the new-order drawer and under "Ajouter une remise" on an order.

## How to get to it (user POV)

- Menu "Remises"; the new-order drawer and the order page use the rules; `/discounts?rule=<id>` opens that rule's edit dialog, or toasts "Cette remise n'existe plus." for an unknown id.

## Driving it with verify

- Handles: heading "Remises", button "Nouvelle remise", dialog "Nouvelle remise", switch "Remise manuelle", toast "Remise « … » créée."
- Tour: the list, the new-rule dialog, the first rule's "Modifier la remise" dialog, each cancelled. Fixture rules: "2 prints et 1 sticker pour 30 €", "3 stickers pour 10 €", "Cadeau" (manual), "Prints A3 : −10 %", "T-shirt et tote bag : −5 €" and more.
- Stored: `verify sql "select name, active from discount_rule where workspace_id = (select id from workspace where name = 'Atelier Mousse') order by name"`.

## Gotchas

- Fixture rules include running and past ones; "Lancer" and "Arrêter" change dates relative to today.
- Not driven to the end: create, edit, start or stop, delete.
