# Orders

Sales recorded as orders, usually attached to a market or fair. Each order records its totals, discounts and margin when written. An import charged above its lines shows its surplus as « {label} (supplément) » with a + sign.

## Sub-features

- `list`: `/orders` grouped by day with the event or "Boutique {source}" or "Hors événement"; columns Référence, Heure, Articles, Remises (an import charged above its lines shows its surplus there as "+ 6,00 €"), Total, Bénéfice réel, Paiement, Source; 20 per page with pagination; "{n} commandes".
- `load-failed`: when the orders (or products, supplier orders) list fails to load, a red notice "Impossible de charger les données." with the reason and a "Réessayer" button replaces the table, never "Aucune commande.".
- `filter-event`: select "Événement" ("Tous" or one event).
- `filter-search`: box "Rechercher une commande" (N° de commande, date, heure…) and select "Tous les canaux".
- `filter-unassigned`: link "{n} commandes avec un article sans produit".
- `badges`: "Remboursée", "Annulée"; warning icons for an item to link or "Coût d'achat inconnu".
- `import`: button "Importer les ventes" (one per ready connected service); "Compléter les coûts d'achat".
- `link-notice`: one banner "{n} article Etsy à associer" (several services: "{n} articles à associer (Etsy, Site web)", summed) with the link "Associer →" (accessible name "Associer les articles", goes to Paramètres).
- `new`: button "Nouvelle commande" opens the modal: Date, Canal de vente, Événement ("Choisir un événement", "Aucun événement à cette date." with "Créer un événement"), Articles (product search "Rechercher un produit…", Variante, Quantité, "Ajouter"), Remises manuelles (chips such as "Cadeau"), Commentaire, running Sous-total and Total, "Enregistrer la commande".
- `leave-guard`: with an item typed in "Nouvelle commande", a reload (or leaving the app) asks first with the browser's own prompt, and a Turbo link click or the browser Back button asks with a native confirm "Abandonner la saisie ?" (refusing keeps the page and the typed form). Cancelling keeps the typed form. This covers every form of the app, in a modal or not.
- `discard-guard`: with an item, a manual discount, a note or another date typed, Esc or "Fermer" opens "Abandonner la saisie ?" (a click on the list behind does nothing); an untouched modal closes at once; the same guard covers every order dialog (postage, comment, supply, split, identify, discount, merge).
- `selection`: ticking rows shows "{n} commandes sélectionnées" with "Recalculer les frais du canal", "Ajouter une fourniture", "Supprimer la sélection" (confirm "Supprimer {n} commandes ?").
- `detail`: `/orders/{id}` "Commande {référence}": back link, then under the title the muted line (badge, date, event link, canal, source, payment, "importée depuis {source}"); header actions left to right: red "Supprimer la commande" (trash icon, set apart), "Fusionner avec…", "Rembourser" (the last two only while not refunded); no primary.
- `detail-items`: card "Articles" (Produit, Qté, Prix unitaire, Total) with icons "Choisir le produit" and "Répartir en plusieurs produits".
- `identify`: dialog "Choisir le produit" for a sale typed on the terminal without a product, button "Associer".
- `split`: dialog "Répartir en plusieurs produits" (Montant payé, Valeur des produits, Remise ajoutée), "Répartir".
- `amount`: card "Montant": Sous-total, remises (each with a remove icon), Frais de port, Total, "Ajouter une remise" (dialog: Remise, "Appliquer").
- `supplies`: card "Fournitures" with "Ajouter une fourniture" (in the card header once a supply is there, in the empty line "Aucune fourniture." before; Fourniture, Variante, Quantité, "Une autre fourniture") and remove.
- `margin`: card "Marge": Encaissé, Coût d'achat, Marge brute, Affranchissement with pencil (dialog "Affranchissement").
- `comment`: card "Commentaire" with pencil (dialog, "Aucun commentaire.").
- `merge`: button "Fusionner avec…" (dialog "Fusionner deux commandes": "Commande à fusionner", "Fusionner les commandes").
- `refund`: button "Rembourser" opens "Rembourser {référence} ?" with "{montant} rendus · {n} articles remis en stock", then "Rembourser {montant}" (normal primary): items return to stock, badge "Remboursée".
- `delete`: "Supprimer la commande" opens "Supprimer {référence} ?", then the danger button "Supprimer la commande".

## How to get to it (user POV)

- Menu "Commandes"; the modal from "Nouvelle commande"; a reference link opens the detail; an event page's "Voir les commandes" goes to `/orders?event=<id>`.
- Detail buttons exist only in the states that allow them: "Rembourser" not on an already refunded order; "Fusionner avec…" is hidden on a refunded order and its dialog only offers orders of the same event, source and channel; "Canal de vente" shows with several channels, "Remises manuelles" with manual rules, "Compléter les coûts d'achat" when costs are missing; supply actions need a canal offering supplies.
- "Importer les ventes" needs a connected service (Paramètres); the link notice needs unlinked service items.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixtures: event "Salon fantastique" covers today + 20 and + 21 days (relative to the load, so reset first), manual rule "Cadeau" (100 %), main channel "Marchés" offers the supply "Pochette", products "Sticker Brume" (12,00 €), "Pin's Escargot" (8,00 €), "Sticker Fougère", "Sticker Champignon" (4,00 €) in stock.
- The journey puts four orders on the day today + 21 (A 10:00, B 10:30, C 11:00, D 11:30); no fixture order is on that day.

- **Look at the list.** Open the menu entry "Commandes". `await page.goto('/orders')`. Heading "Commandes", the "Événement" select and the rows grouped by day.
- **Guard a half-typed modal.** "Nouvelle commande", Esc closes an untouched modal; then pick "Sticker Mousse", "Ajouter", Esc. `await page.keyboard.press('Escape')`. The alert dialog "Abandonner la saisie ?" appears; "Continuer la saisie" keeps the draft.
- **Place four orders.** In the modal, for each: `fillDate(form.getByRole('group', { name: 'Date', exact: true }), '<day>T10:00')`, `choose(form.getByRole('combobox', { name: 'Produit' }), /^Sticker Brume/)`, `await form.getByLabel('Quantité', { exact: true }).fill('2')`, `await form.getByRole('button', { name: 'Ajouter', exact: true }).click()`, then `await form.getByRole('button', { name: 'Enregistrer la commande' }).click()`. The event select shows "Salon fantastique", the total updates (`order-total`: 24,00 for A), the toast "Commande CMD-… enregistrée." appears and the modal stays open with an empty draft. B (Escargot) also types the comment "Verify fusion" and clicks the chip `getByRole('button', { name: 'Cadeau', exact: true })` (total 0,00); C and D type their comments "Verify remboursée" and "Verify supprimée". "Fermer" closes the modal.
- **Filter and search.** `choose(page.getByRole('combobox', { name: 'Événement' }).first(), 'Salon fantastique')`, `page.getByLabel('Rechercher une commande').fill(<ref A>)`, `choose(page.getByRole('combobox', { name: 'Canal de vente' }), 'Boutique Etsy')`. Only matching rows stay; the new orders disappear under "Boutique Etsy".
- **Select and recompute.** Tick `getByRole('checkbox', { name: 'Sélectionner la commande <ref A>' })`; the bar "1 commande sélectionnée" appears; "Recalculer les frais du canal" toasts "Frais recalculés pour 1 commande."
- **Manual discount on B's page.** Open B from its link. "Retirer Cadeau" (total 8,00), "Ajouter une remise" then "Appliquer la remise" (toast "Remise « Cadeau » appliquée.", total 0,00), "Retirer Cadeau" again (toast "Remise « Cadeau » retirée.", total 8,00).
- **Merge B into A.** On A: `await page.getByRole('button', { name: 'Fusionner avec…' }).click()`; the dialog "Fusionner deux commandes" preselects the closest order (B); "Fusionner les commandes". Toast "Commande <ref B> fusionnée dans celle-ci."; A now lists "Pin's Escargot" and totals 32,00.
- **Comment, postage, supplies on A.** "Modifier le commentaire" fills "Verify commentaire" (toast "Commentaire enregistré."); "Modifier l'affranchissement" fills 1,50 (toast "Affranchissement enregistré.", card "Marge" shows 1,50); in the card "Fournitures", "Ajouter une fourniture" with quantity 2 (toast "Fourniture ajoutée.", "2 × Pochette…"), remove it through "Retirer Pochette…" and "Retirer la fourniture" (toast "« … » retirée."), then add 1 again.
- **Refund C.** "Rembourser", then "Rembourser {montant}". Toast "Commande remboursée." and the badge "Remboursée le …".
- **Delete D.** "Supprimer la commande", then the danger button "Supprimer la commande". The page returns to `/orders` and D is gone.
- **Fill missing buying costs.** If the header button "Compléter les coûts d'achat" shows, click it: toast "{n} ligne(s) a/ont reçu leur coût d'achat." or the refusal "Aucun coût d'achat connu…". This writes costs on fixture orders: run `verify reset` afterwards.
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/orders.mjs` saves `order-10h00-filled`/`-saved` (and 10h30, 11h00, 11h30), `order-B-gift`, `order-A-merged`, `order-A-final`, `order-C-refunded`, `orders-final` and prints `proof:` lines with the four references. Then `verify sql "select note, subtotal_cents, total_cents, postage_cents, supplies_cost_cents, refunded_at is not null as refunded from \"order\" where note like 'Verify%' order by note"` returns `Verify commentaire|3200|3200|150|5|f` and `Verify remboursée|400|400|0|0|t` (B, merged away, and D, deleted, have no row; the cost 5 is one "Pochette Petite" at 5 cents); `verify sql "select s.label, s.quantity from order_supply s join \"order\" o on o.id = s.order_id where o.note = 'Verify commentaire'"` returns one `Pochette…|1` row; `verify sql "select sum(l.quantity) from order_line l join \"order\" o on o.id = l.order_id where o.note = 'Verify commentaire'"` returns `3`. Finish with `verify reset`.

## Gotchas

- The event select offers only the signed-in workspace's events that cover the chosen date; the journey uses "Salon fantastique" at today + 21 days because fixture dates move with the load (a stale stack may no longer cover it: `verify reset`). "Marché des créateurs" is 12 days ago and already holds orders.
- The modal stays open after a save (empty draft) and the toast list keeps earlier toasts for 3.5 s: read the reference from the newest toast.
- Fixture orders show warning triangles for unknown buying cost.
- Merge preselects the order nearest in time; B (10:30) is nearer to A (10:00) than C and D, so it is the one merged.
- Not driven, missing precondition: identify ("Choisir le produit") and split ("Répartir en plusieurs produits") need an order line without a product, which only an imported terminal sale has (no fixture order has one; `verify` never configures a connected service and the fake SumUp, Etsy and website gateways exist only in the e2e stack); "Importer les ventes" and the notice "article Etsy à associer" need a ready connected service; the "Annulée" badge needs an imported cancelled order (the journey only counts the badges); the list's red notice "Impossible de charger les données." needs a failing API; selection actions "Supprimer la sélection" and the batch supply form are covered by the tour up to the confirm and not saved; the Esc guard of the other order dialogs is not repeated.
