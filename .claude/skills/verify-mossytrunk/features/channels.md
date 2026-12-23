# Sales channels

Where products are sold (a market stall, an online shop, direct sales), each with its own prices, per-order costs and the supplies it offers. One channel is the main one; its prices are the product prices.

## Sub-features

- `help`: under the title the line "Chaque canal a ses prix et ses commandes." and the toggle "Comment ça marche ?" (`aria-expanded`) revealing the full explanation.
- `list`: `/channels` "Canaux de vente": name link, kind as muted text after the name (Marché, En ligne, Vente directe), "Canal principal" success pill with a star, "Lié à {service}" or "Lié à aucun service", costs summary "Frais : …", edit and delete icons.
- `add`: "Ajouter un canal": Nom ("Boutique Etsy"), Type as a neutral segmented radio group (Marché, En ligne, Vente directe; the selected kind's hint sits on the label line), Service lié; toast "Canal « … » ajouté."
- `edit-main`: editing the main channel "Marchés": the Type choices are disabled with the aside "Le canal principal reste un marché." (the API answers 422 to another kind).
- `detail`: `/channels/{id}`: "Réglages" (Type, Service lié), "Modifier", and the red "Supprimer {nom}" first, set apart (trash icon, not on the main channel).
- `costs`: card "Frais par commande": "Ajouter un frais" (Nom, placeholder "Ex. Frais de transaction Etsy", Montant "€ par commande" or "% de la commande"), edit, delete; empty "Aucun frais. Ajouter un frais" (the add button sits in that line, not in the card header, until a cost exists).
- `supplies`: card "Fournitures": chips of the supplies offered on this channel (they can be added to its orders).
- `prices`: card "Prix": search "Rechercher un produit", table Produit (one row per format of a product sold in formats), Prix {principal} (not on the main channel), Prix {canal} ("Suit le prix …"), edit pencil (dialog "Prix sur {canal}", described by the product name, "Suivre le prix …").
- `prices-batch`: button "Modifier les prix affichés" (dialog "Modifier les prix", described by the channel name, on the products the search shows): new price fixed, derived from another price with an adjustment in % or €, or follow the main price; preview; "Appliquer à n produits".
- `main`: on the main channel the card says its prices are the product prices.

## How to get to it (user POV)

- Menu "Canaux de vente"; a channel's name; the new-order modal's "Canal de vente" select; Paramètres services link a channel to a service.
- Delete is hidden on the main channel.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixtures: channels "Marchés" (main, offers "Pochette"), "Boutique Etsy", "Site web"; supplies "Pochette", "Enveloppe kraft", "Flyer"; ten "Sticker" products, each at its main price. The journey creates its own channels, named "Verify …".

- **Look at the list.** Menu "Canaux de vente". `await page.goto('/channels')`. Heading "Canaux de vente", the link "Marchés" with the badge "Canal principal".
- **Check the main channel.** `await page.getByRole('button', { name: 'Modifier Marchés' }).click()`. The dialog "Modifier le canal" (described by "Marchés") shows the aside "Le canal principal reste un marché." with the Type choices disabled; Esc closes it unsaved. There is no "Supprimer Marchés" button.
- **Add two channels.** `await page.getByRole('button', { name: 'Ajouter un canal' }).click()`, `dialog.getByLabel('Nom').fill('Verify Boutique')`, `dialog.getByRole('radio', { name: /^En ligne/ }).click()`, `dialog.getByRole('button', { name: 'Ajouter le canal' }).click()`. Toast "Canal « Verify Boutique » ajouté." and the link in the list. Repeat for "Verify éphémère" with "Vente directe".
- **Delete the throwaway one.** `page.getByRole('button', { name: 'Supprimer Verify éphémère' })`, then `page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer le canal' })`. Toast "Canal « Verify éphémère » supprimé.".
- **Edit.** Open the "Verify Boutique" link, `page.getByRole('button', { name: 'Modifier', exact: true })`: the dialog "Modifier le canal" (described by "Verify Boutique"); the name becomes "Verify Comptoir" and the type "Vente directe"; "Enregistrer le canal". Toast "Canal « Verify Comptoir » modifié." and the heading changes.
- **Add and edit a cost.** In the region "Frais par commande": "Ajouter un frais", `dialog.getByLabel('Nom').fill('Commission Verify')`, `dialog.getByRole('spinbutton').fill('10')`, "Ajouter le frais" in the dialog: toast "Frais « Commission Verify » ajouté." and "10 %". "Modifier Commission Verify", 12, "Enregistrer le frais": toast "Frais « Commission Verify » modifié." and "12 %".
- **Add and delete a fixed cost.** "Ajouter un frais", name "Frais fixe Verify", "€ par commande", 0,30. Toast "Frais « Frais fixe Verify » ajouté."; then "Supprimer Frais fixe Verify" and "Supprimer le frais": toast "Frais « Frais fixe Verify » supprimé.".
- **Offer supplies.** In the group "Fournitures", click the chips "Enveloppe kraft" then "Pochette" then "Pochette" again. Each click saves (`PUT …/supplies`) with the toast "Fournitures du canal enregistrées."; only "Enveloppe kraft" stays selected.
- **Batch prices.** Type "Sticker" in `getByRole('searchbox', { name: 'Rechercher un produit' })`, click "Modifier les prix affichés". In the dialog "Modifier les prix": `choose(… 'Nouveau prix', "D'après un autre prix")`, `choose(… 'À partir de', 'Marchés')`, Ajustement 10 (%), Tab. The list "Aperçu" shows the new prices; "Appliquer à n produits" toasts "n produits mis à jour." and every sticker row shows its price + 10 %.
- **One price.** Search "Sticker Brume", `page.getByRole('button', { name: 'Modifier le prix de Sticker Brume' })`, dialog "Prix sur Verify Comptoir", `price.getByLabel('Prix', { exact: true }).fill('10')`, "Enregistrer le prix". Toast "Prix de Sticker Brume enregistré." and the row shows 10,00. A reload keeps "12 %".
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/channels.mjs` saves `channels-list`, `channel-main-edit`, `channels-added`, `channel-delete-confirm`, `channel-edit-filled`/`-edited`, `channel-cost-filled`, `channel-costs`, `channel-supplies-two`/`-one`, `channel-batch-filled`/`-applied`, `channel-price-filled`/`-saved`, `channel-reloaded`. Then `verify sql "select name, kind, main from sales_channel where name like 'Verify%' order by name"` returns `Verify Comptoir|direct|f` only; `verify sql "select co.label, co.kind, co.amount from sales_channel_cost co join sales_channel c on c.id = co.channel_id where c.name = 'Verify Comptoir' order by co.label"` returns `Commission Verify|percent|1200`; `verify sql "select p.name from sales_channel_supply s join product p on p.id = s.product_id join sales_channel c on c.id = s.channel_id where c.name = 'Verify Comptoir'"` returns `Enveloppe kraft`; `verify sql "select p.name, pr.price_cents from product_channel_price pr join product p on p.id = pr.product_id join sales_channel c on c.id = pr.channel_id where c.name = 'Verify Comptoir' and p.name in ('Brume', 'Mousse') order by p.name"` returns `Brume|1000` and `Mousse|440`. Finish with `verify reset`.

## Gotchas

- Fixture channels: "Marchés" (main), "Boutique Etsy", "Site web". The main channel can be edited (its Type is locked to "Marché") but never deleted; the other two can be edited and deleted.
- "Service lié" is left on "Aucun": linking a channel to a service needs the service configured in Paramètres, and `verify` never configures a real connected service (the fake SumUp, Etsy and website gateways exist only in the e2e stack), so the "Lié à {service}" badge for a new channel is not driven.
- Each batch or supply click reloads the page's data, and a supply save can take over 5 s on the dev stack: a click made before the chip shows its new state is lost. Wait for the save response, then for the chip's `data-state` to flip, as the journey does.
- Not driven: the "Suivre le prix {principal}" switch of the price dialog (the batch gives every sticker its own price first), the batch mode "Suivre les prix …", and the empty states "Aucun frais." and "Aucun produit.".
