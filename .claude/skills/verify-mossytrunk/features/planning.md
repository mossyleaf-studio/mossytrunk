# Planning

What to prepare before events and releases: restock orders to place with suppliers and release steps of designs, as dated tasks.

## Sub-features

- `overdue`: card "Plus de 3 jours de retard", above "À faire", only while something is overdue: groups "Designs", "Collections", "Commandes", "Réassorts"; each item "n jours de retard"; a release's late steps with "C'est fait", "Tout est fait" (a failure reloads the planning, showing what was ticked), "Replanifier"; a commission "C'est fait" and "Ajouter des jours"; a restock "Commandé" and "Modifier"; "Tout replanifier" from two releases. The dialog "Replanifier le travail en retard" lists "Sortie : ancienne → nouvelle", asks "Nouvelle sortie de …" when the event no longer fits, "Enregistrer le nouveau planning"; toast "Planning mis à jour."
- `page`: `/planning` "Planning": the card "À faire" first (after the alert), then "Vue d'ensemble"; no summary strip.
- `overview`: card "Vue d'ensemble" (after "À faire"): week timeline with "Aujourd'hui"; a restock row reads its note over the supplier, its diamond has "à commander avant le …" or "commandé" beside it; empty "Aucun événement ni sortie à venir."
- `agenda`: card "À faire", one-line rows (checkbox, title, context, date, relative day, pill; restocks also "Passer la commande" and an "Actions : {fournisseur}" menu with edit and delete): blocks "En retard", "Cette semaine" ("Rien à faire cette semaine."), "En attente", "Plus tard"; each row ticks, shows "Pour {nom}", "J 1/3", "dans n j". A ticked row is crossed out, stays 650 ms (unticking it then cancels), then fades out and the rows below slide up; a row that changes block fades out of one and into the other.
- `restock-new`: "Préparer un réassort": Fournisseur and Événement (required; "Aucun événement à venir" when none; options read "nom · dates", with "· Pas confirmé" for an event to apply or applied, whose badge also shows under the field, on its "À faire" rows, its late-work item and its timeline lane, and "Événement refusé" / "Événement abandonné" once refused or dropped) on one row, Note and "Délai de commande" on the next (aside "jours", then "jours · du fournisseur" while the value is the supplier's; the spinbutton is "Délai de commande en jours"), "Préparer le réassort"; toast "Réassort chez … préparé."
- `restock-row` (on the event page: fixed columns checkbox, name, day, pill, action or supplier order link, icons): "Commander chez {fournisseur}", "À commander avant le …", "Pour le …" (planning only, for a restock without event), pill "En retard" (danger), "À commander" (neutral clock) or "Commandé le …" (success); its icons are labelled "Modifier le réassort {fournisseur}" and "Supprimer le réassort {fournisseur}"; link "Passer la commande" opens `/supplier-orders?restock=<id>&supplier=<id>` with a prefilled supplier order; checkbox to tick it ordered by hand; edit, "Supprimer le réassort".
- `commission-work`: a commission's planned work (commissions.md) is a row "Commande" in the blocks of "À faire" (checkbox named after the commission, link to it) and a lane of "Vue d'ensemble"; releases it pushes past their event read "Ne tient plus avant l'événement". Driven by `steps/commissions.mjs`, not `planning.mjs`.
- `release-steps`: rows of a release plan (see designs.md) with their dates; "Fait" (success), "En retard" (danger), "En cours" (warning), "À venir" and "En attente" (neutral, clock); the edit icon is "Modifier la sortie du {jour}".
- `event-prep`: the event page's "Préparation" card shows the same tasks for one event.
- `mossydew`: a user who linked their MossyDew (Paramètres › MossyDew, settings.md) gets each step left to do as a task of the chosen project (planning R19 to R27). It shows nothing on this page: opening it, or saving a change, sends the sync after the answer.
- `margin`: default "Marge" in Paramètres › Planning (with "Jour de repos" and default release steps), override "Jours de marge avant l'événement" per event.

## How to get to it (user POV)

- Menu "Planning"; the dashboard card "À traiter" ("Planning →", accessible name "Voir le planning"); an event's "Préparer un réassort"; a design or collection's "Planifier la sortie".
- Tasks appear only when an upcoming event or a planned release exists.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixture "Salon fantastique" (in 20 days) carries two restocks, "Tirages A3 Forêt" (to order) and "Tirages A4 Rivière" (ordered), and a collection release with four steps ("Finaliser les fichiers" done, "Contrôler et conditionner" not). Supplier "Atelier Textile" has no lead time; "Imprimerie du Lac" has 10 days.

- **Open the page.** Menu "Planning". `await page.goto('/planning')`. Heading "Planning", card "À faire" then card "Vue d'ensemble", no chips.
- **Prepare a restock.** Press "Préparer un réassort"; "Fournisseur" `Atelier Textile`, "Note" `Verify réassort`, "Événement" `Salon fantastique`, "Délai de commande en jours" `30` (late whatever the margin), then `await dialog.getByRole('button', { name: 'Préparer le réassort', exact: true }).click()`. Toast "Réassort chez Atelier Textile préparé."; a row "Commander chez Atelier Textile" with badge "En retard" and the link "Passer la commande" (`/supplier-orders?restock=…&supplier=…`).
- **Edit it.** In that row, open the row menu `await row.getByRole('button', { name: /^Actions : / }).click()`, then the item "Modifier le réassort", "Note" `Verify réassort modifié`, "Enregistrer le réassort". Toast "Réassort chez Atelier Textile modifié."
- **Tick it ordered.** `await row.getByRole('checkbox', { name: 'Commandé' }).click()`. Its order-by day has passed, so once ordered it is done and is crossed out then leaves "À faire" (`rowOf('Verify réassort modifié')` counts 0 after a reload); an ordered restock whose day is still ahead stays with the badge "Commandé le {date}" and no "Passer la commande", as the fixture "Tirages A4 Rivière".
- **Tick a release step.** `await page.getByRole('checkbox', { name: 'Contrôler et conditionner' }).click()`, then reload: a done step is crossed out, then leaves "À faire" (`rowOf('Contrôler et conditionner')` counts 0) while "Photos et annonce" stays.
- **See it on the event.** Open "Salon fantastique" from "Marchés & salons": card "Préparation" with "Prêt le …" and the new "Commander chez Atelier Textile".
- **Overdue work.** The journey plans a collection "Verify retard" released 20 days ago through the API: the dashboard's "À traiter" starts with it and the planning's card "Plus de 3 jours de retard" shows it; "Replanifier : Verify retard" opens the dialog, "Enregistrer le nouveau planning" moves the release and the card goes. Shots `dashboard-overdue`, `planning-overdue`, `planning-overdue-replan`, `planning-overdue-replanned` at 390, 1024, 1280 and 1440 px.
- **Delete a restock.** In the row of "Tirages A3 Forêt", the row menu "Actions : …", the item "Supprimer le réassort", then the same label in the confirm box. Toast "Réassort chez Imprimerie du Lac supprimé." and the row is gone. (The restock the recipe created stays, so its stored state can be read.)
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/planning.mjs` saves shots `planning-page`, `planning-restock-filled`, `planning-restock-prepared`, `planning-restock-edit-filled`, `planning-restock-edited`, `planning-restock-ticked`, `planning-step-ticked`, `planning-event-preparation`, `planning-restock-delete-confirm`, `planning-restock-deleted`. `verify run .claude/skills/verify-mossytrunk/steps/commissions.mjs` saves `planning-commission` at 390, 1024, 1280 and 1440 px: the planned commission's row in "À faire" and its lane in "Vue d'ensemble". Then:
  - `verify sql "select note, lead_days, ordered_on is not null from restock where note like 'Verify réassort%'"` returns `Verify réassort modifié|30|t`.
  - `verify sql "select count(*) from restock where note = 'Tirages A3 Forêt'"` returns `0` (and `Tirages A4 Rivière` is still there).
  - `verify sql "select s->>'done' from release_plan, jsonb_array_elements(steps::jsonb) s where s->>'label' = 'Contrôler et conditionner'"` returns `true` (labels are stored with escaped accents, so match the parsed JSON, not its text).

## Gotchas

- The fixture's "Salon fantastique" is 20 days ahead, so its tasks may be "Plus tard", a collapsed block: the steps file opens it before looking for a row.
- A restock is "En retard" when its order-by day (the event's ready-by day minus the lead time) has passed; the recipe's 30 days make it so, the fixtures' 10 days do not.
- Number fields commit on blur: press Tab after typing the lead time.
- Not driven: the MossyDew sync (the dev stack would call the real MossyDew; proven by `MossyDewSyncTest` and `MossyDewCompletionTest` on the fake), "Passer la commande" is read (its link is printed) but not followed (the supplier order form is in supplier-orders.md); ticking a restock from the event page's "Préparation" card (same call as on the page); "Planifier la sortie" of a design or collection (designs.md); the default "Marge" and "Jour de repos" in Paramètres (settings.md); the empty "Aucun événement ni sortie à venir." (needs a workspace without upcoming events: `autre` has none, `VERIFY_ACCOUNT=autre` shows it).
