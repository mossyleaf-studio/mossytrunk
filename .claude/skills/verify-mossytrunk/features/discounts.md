# Discounts

Rules that lower the price of an order: automatic ones apply to orders that meet their conditions; manual ones are chosen by hand on an order.

## Sub-features

- `load-failed`: when the rules fail to load, a red notice "Impossible de charger les données." with the reason and a "Réessayer" button replaces the tables.
- `help`: under the title the line "Appliquées automatiquement pendant leur période, la plus avantageuse d'abord." and the toggle "Comment ça marche ?" (`aria-expanded`, closed on load) revealing the full explanation.
- `list`: `/discounts` "Remises": a table headed "En cours et à venir · n" (columns "Conditions → remise", "Prix normal", "Économie client", "Active") and a collapsed section "Passées" with its count; each row shows the name, the period ("Du … au …", "À partir du …", "Jusqu'au …", "Dès maintenant, sans fin") with an "À venir" badge when upcoming, the conditions as chips ("2 × Print + 1 × Sticker → pour 15,00 €"), "Prix normal" and "Économie client" (ranges "32,00 € à 42,00 €"), the switch "Active" (`aria-checked` true while running), edit and delete.
- `new`: "Nouvelle remise" dialog: Nom ("2 prints et 1 sticker pour 15 €"), one switch line "Remise manuelle" followed by the muted "sinon appliquée automatiquement", "Si la commande contient" (hidden for a manual rule), "Alors", Période (collapsible); "Créer la remise".
- `conditions`: under "Si la commande contient", one card per condition (group "Condition n"): "Au moins [n] articles parmi" and one search "+ catégorie ou produit" (combobox "Catégories et produits de la condition n", groups "Catégories" and "Produits", menu stays open for several picks and the search text is emptied after each pick, picking a picked option removes it); picks are chips with "Préciser {label}" (collection and variant popover; the variants offered include the combinations « 15x15 · vert », plus the bare formats for a product) and "Retirer {label}"; "ET" between cards; "Ajouter une condition" focuses the new search; "Retirer la condition n".
- `action`: section "Alors": live "Prix normal … · économie …", Type d'action "Prix fixe" (Prix), "Remise en €" (Montant), "Remise en %" (Pourcentage), then a summary line ("2 Print et 1 Sticker → pour 15,00 €"); for manual rules "Prix de la commande".
- `period`: "Début" and "Fin" ("Dès maintenant, sans fin").
- `toggle`: the switch "Active" of the row, tooltip "Lancer : la remise commence aujourd'hui" / "Arrêter : dernier jour de la remise fixé à hier"; an expired rule has no switch, only "Expirée".
- `edit`: "Modifier {nom}" dialog "Modifier la remise", "Enregistrer la remise".
- `delete`: "Supprimer {nom}" with confirmation.
- `limits`: a save above 50 targets, or a 201st rule, keeps the dialog and its values and shows the maximum in an error message.
- `manual-use`: a manual rule shows as a chip under "Remises manuelles" in the new-order modal ; on an order, "Ajouter une remise" opens a dialog: pick it in "Remise", then "Appliquer la remise" (absent on a refunded order or without a manual rule).

## How to get to it (user POV)

- Menu "Remises"; the new-order modal and the order page use the rules; `/discounts?rule=<id>` opens that rule's edit dialog, or toasts "Cette remise n'existe plus." for an unknown id.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixture rules exist ("3 stickers pour 10 €", "Cadeau" (manual) and more); the category "Sticker" exists. The journey creates its own rules, all named "Verify …".

- **Look at the list.** Menu "Remises". `await page.goto('/discounts')`. Heading "Remises", column header "En cours et à venir · n".
- **Create an upcoming automatic rule.** `await page.getByRole('button', { name: 'Nouvelle remise' }).click()`; in the dialog `form.getByLabel('Nom').fill('Verify 2 stickers')`, `form.getByLabel('Quantité de la condition 1').fill('2')`, `form.getByRole('combobox', { name: /^Catégories et produits de la condition 1/ }).fill('Sticker')` then click the option named exactly "Sticker" (`getByRole('option', { name: 'Sticker', exact: true })`: product options show their category name too) (the menu stays open: `Escape` closes it), `form.getByRole('group', { name: "Type d'action" }).getByRole('button', { name: 'Remise en €' }).click()`, `form.getByRole('spinbutton', { name: 'Montant', exact: true }).fill('1')`, open `form.getByRole('button', { name: /^Période/ })` and `fillDate(form.getByRole('group', { name: /^Début/ }), '<today + 30 days>')`. The line "Prix normal … · économie …" appears (`discount-rule-pricing`) and the summary (`discount-rule-summary`). "Créer la remise": toast "Remise « Verify 2 stickers » créée." and the rule in "En cours et à venir" with the "À venir" badge.
- **Edit.** `item.getByRole('button', { name: 'Modifier Verify 2 stickers' })` opens "Modifier la remise"; the amount becomes 2, "Enregistrer la remise": toast "Remise « Verify 2 stickers » mise à jour." and "Économie client" shows 2,00.
- **Start.** `item.getByRole('switch').click()` on the upcoming rule. Toast "Remise « Verify 2 stickers » lancée à partir d'aujourd'hui." and, after a reload, the switch is on (`aria-checked`).
- **Stop refused the same day.** Click the same switch again. The error toast "Cette remise commence aujourd'hui : modifiez ses dates ou supprimez-la pour l'arrêter." appears and, the rule's switch is still on. Then close the error toast (its « Fermer » button): while it shows, the next `Escape` in a pop-in goes to it instead of the open category list.
- **Stop a rule that started earlier.** Create "Verify Passé" (category Sticker, "Remise en €" 1, "Début" today - 10 days), then click its switch. Toast "Remise « Verify Passé » arrêtée : elle s'est terminée hier."; the rule moves to "Passées" (collapsed: click its trigger "Passées"), shown "Expirée", no switch.
- **Create a manual rule.** "Nouvelle remise", name "Verify Cadeau 50 %", `form.getByRole('switch', { name: 'Remise manuelle' }).click()` (the "Si la commande contient" section disappears), "Remise en %", `form.getByRole('spinbutton', { name: 'Pourcentage' }).fill('50')`, "Créer la remise". The rule shows "Manuelle · toute la commande".
- **Delete it.** `item.getByRole('button', { name: 'Supprimer Verify Cadeau 50 %' })`, then `page.getByRole('alertdialog').getByRole('button', { name: 'Supprimer la remise' })`. Toast "Remise « Verify Cadeau 50 % » supprimée." and the row is gone.
- **Open an unknown rule.** `await page.goto('/discounts?rule=inconnue')`. Toast "Cette remise n'existe plus."
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/discounts.mjs` saves `discount-upcoming-filled`/`-created`/`-edit`/`-started`, `discount-stop-refused`, `discount-running-filled`/`-stopped`, `discount-manual-filled`/`-created`, `discount-delete-confirm`, `discount-unknown-rule` and prints the pricing preview. Then `verify sql "select name, \"trigger\", action_kind, action_value, valid_start - current_date as start_offset, valid_end - current_date as end_offset from discount_rule where name like 'Verify%' order by name"` returns `Verify 2 stickers|automatic|amountOff|200|0|` (started today, no end) and `Verify Passé|automatic|amountOff|100|-10|-1` (ended yesterday); `verify sql "select r.name, c.quantity from discount_condition c join discount_rule r on r.id = c.rule_id where r.name like 'Verify%' order by r.name"` returns `Verify 2 stickers|2` and `Verify Passé|1`; `verify sql "select count(*) from discount_rule where name like 'Verify Cadeau%'"` returns `0`. Finish with `verify reset`.

## Gotchas

- The browser log shows one `422 DELETE /api/discount-rules/<id>/activation`: it is the refused stop of the rule started today, which the recipe expects.
- A rule started today cannot be stopped the same day (its end would precede its start): stop a rule whose "Début" is in the past, or delete the one that started today.
- Fixture rules include running and past ones; "Lancer" and "Arrêter" change dates relative to today. Offsets in the proof query come from the database date, which can differ by a day from the browser's near midnight.
- Not driven: the red notice "Impossible de charger les données." (needs a failing API); a rule's use on an order (see `orders.md`, where the fixture "Cadeau" is applied and withdrawn); product, variant and collection precision and several targets in one condition (the journey builds only a category condition).
