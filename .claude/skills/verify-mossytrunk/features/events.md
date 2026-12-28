# Markets and fairs

An event is a market or fair with dates, expenses, donations, a preparation margin, a sales target and a result report. Orders, order checks and stock checks hang on it.

## Sub-features

- `load-failed`: when the events fail to load, a red notice "Impossible de charger les données." with the reason and a "Réessayer" button replaces both cards, never "Aucun événement à venir.".
- `list-upcoming`: card "À venir": table Quand ("dans N jours" or "En cours"), Événement (over its place and dates), "Dépenses engagées", "Résultat"; empty "Aucun événement à venir. Créez-en un pour y rattacher des commandes."
- `list-unconfirmed`: card "Pas encore confirmés", only when an event is not confirmed, between "À venir" and "Passés": Statut (À candidater, Candidature envoyée, Refusé, Abandonné), name over place and dates ("juillet 2027 (dates approximatives)"), Candidatures.
- `status`: field "Statut" in the dialog. When not "Confirmé": "Jours exacts" / "Un mois" (a "Mois" select), "Ouverture des candidatures", "Clôture des candidatures" (Un jour précis, Jusqu'à l'événement, Pas annoncée), "Jour de clôture", "Lien du formulaire". Its page shows the status, applications, "Formulaire de candidature" (new tab) and the expenses with "Ces montants ne comptent pas…"; no report, target, order check, stock check, donation or restock button.
- `status-buttons`: header of `/events/{id}`, between "Modifier" and the other actions: "J'ai candidaté" and "Abandonner" on an event to apply to, "Accepté" and "Refusé" on an applied one. One click, toast "Événement « … » mis à jour.". "Accepté" on an approximate month opens the card "Jours exacts de l'événement" (group "Dates", "Confirmer l'événement", "Annuler").
- `list-past`: card "Passés": sortable table Événement (its column also holds the date and the "Date" sort button), Jours, Commandes, CA, Dépenses, Résultat, Marge (share kept bar), Par jour; icon "Commande manquante probable (N)". At 40rem wide or less, "À venir" and "Passés" rows stack into blocks, each figure with its label; the sort buttons of "Passés" wrap above the rows.
- `new`: button "Nouveau marché ou salon": Nom and Lieu on one row, Dates (range), Préparation (days before; the aside "suit l'atelier : {n} jours" shows the workshop margin kept when empty), an empty submit shows "{n} champs à corriger." and focuses Nom, "Créer l'événement"; toast "Événement « … » créé."
- `new-from-link`: `/events?new` opens the dialog directly (the dashboard's "Créer un événement").
- `detail`: `/events/{id}`: title with the place and dates as a muted line under it; header buttons "Modifier", the link "Faire l'inventaire", the menu « Plus » (items "Vérifier les commandes", a link, and "Ajouter un don", which opens the dialog) and, last, the primary "Ajouter une dépense". No delete: an event cannot be deleted yet.
- `edit`: dialog "Modifier l'événement" with the same fields.
- `preparation`: card "Préparation" (always on an upcoming event, to apply or applied included; a refused or dropped one only while something is linked, without "Préparer un réassort", on an ongoing one only while it has a release or a restock, never on a past one): "Prêt le {jour}", "Sorties" (each release framed under its collection: "Sortie le …", then one row per step on fixed columns: checkbox, name with its muted detail, dates, pill), "Réassorts" (rows on the same columns: checkbox, "Commander chez …" with its note, "À commander avant le …", its own pill column "À commander" / "Commandé le …", then the button "Passer la commande" or the supplier order link, edit and delete icons), "Préparer un réassort" (the card's button once it holds something; while empty the line "Rien à préparer pour cet événement pour l'instant." carries the link-styled action "Préparer un réassort"), "Rien à préparer pour cet événement pour l'instant."
- `report`: an upcoming event without orders shows "Dépenses engagées" (amount, "Pas encore de ventes…") instead; otherwise receipt "Résultat": Chiffre d'affaires, Coût d'achat, Dépenses, Fournitures, Frais des canaux, Fournitures consommées (inventaire), Dons reçus; "Ventes brutes", "Remises accordées", "{n} commandes", link "Voir les commandes".
- `target`: card "Objectif de ventes": Par jour, Sur l'événement, "Ventes médianes par jour", Déjà vendu, Reste à vendre, "Objectif atteint", or "Objectif hors d'atteinte".
- `recap`: sold items by category (lines hors catalogue keep one row per name under "Sans catégorie", tagged "Hors catalogue", never merged into "Produit inconnu", so the recap adds up to the turnover), checkbox "Afficher le détail des articles", "Coût d'achat inconnu (0 €)".
- `expenses`: table "Dépenses" (Libellé, Montant, Actions, Total); "Ajouter une dépense" (Libellé "Stand, train, hôtel…" and Montant on one row, switch "Répartir sur plusieurs événements" with Nombre d'événements / Jusqu'au); edit and delete per row; "partagée sur N événements".
- `donations`: table "Dons"; "Ajouter un don" (Montant, Libellé); delete per row.
- `discrepancies`: banner "Commande manquante probable : N article (≈ montant de ventes)" with a table Article, Manquants, "Inventaire du" and "Classer l'écart" (a confirm box "Classer l’écart", buttons "Annuler" and "Classer"); the fixture's "Marché des créateurs" shows it.
- `order-check`: `/events/{id}/check` "Vérification des commandes" (under the title the line "Cochez chaque commande quand elle est bonne…" and the toggle "Comment ça marche ?"): progress "Commandes vérifiées" (x / y), switch "Seulement les commandes à vérifier", one row per order with a tick "Commande {réf} vérifiée", "Remboursée", "Produit inconnu", "Arrêter pour l'instant", "Passer à l'inventaire", "Retour à l'événement", "Plus aucune commande à vérifier."
- `stock-check`: `/events/{id}/stock-check` "Inventaire": search, switch "Seulement les articles vendus à l'événement (et les fournitures)", table Article, Vendus à l'événement, Stock attendu, Compté, Écart, "Conforme", "{n} articles comptés", "Enregistrer l'inventaire" (a refused save shows an error toast and the page stays on the count; the counts typed are kept in the browser per event and restored on reload until a save succeeds; the save button stays disabled after a success).
- `calendar`: `/events/calendar`, same title, "Liste / Calendrier" switch and "Nouveau marché ou salon" as the list: the period as the card heading (kept in `?from=YYYY-MM`), "Reculer de 3 mois", "Aujourd'hui" (unavailable on the opening period), "Avancer de 3 mois"; today's line "Auj. …"; bands "À candidater", "À vérifier", "Candidature envoyée", "Confirmés"; each row: name link, place and dates, reading (danger when closing within 14 days), overlap warning, marks with their text on hover or focus and the day or dates written beside; legend of five marks. "Aucun événement à afficher." / "Rien sur cette période."; creating an event there shows it in place.
- `back`: link "← Marchés & salons".

## How to get to it (user POV)

- Menu "Marchés & salons"; a row or a name link in either card; the dashboard's event bars; an order's event link.
- The calendar: the "Calendrier" link of the "Liste / Calendrier" switch in the header of "Marchés & salons" ("Liste" comes back).
- "Vérifier les commandes" is in the « Plus » menu and "Faire l'inventaire" a button on the event page; the status buttons on the page of an event to apply to or applied; the "Préparation" card (and "Prêt le…") on an upcoming event, or an ongoing one with a release or a restock; "Préparer un réassort" only on an upcoming event.
- The target card shows only on an event not yet past with expenses, and its history needs past events with sales; the missing-order banner needs a stock check that found fewer items than expected.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- Fixture events "Marché des créateurs" (12 days ago, with a stock check that left two missing items) and "Salon fantastique" (in 20 days). The recipe creates "Verify Market" 60 days ahead, so it lands in "À venir".

- **Calendar.** Link "Calendrier", then "Avancer de 3 mois", "Aujourd'hui" and "Reculer de 3 mois"; "Nouveau marché ou salon" creates an event shown in place; "Liste" comes back. Shots `events-calendar`, `events-calendar-next`, `events-calendar-created`.
- **Open the form.** Choose "Nouveau marché ou salon". `await page.getByRole('button', { name: 'Nouveau marché ou salon' }).click()`. The dialog "Nouveau marché ou salon" opens.
- **Create.** Fill "Nom" `Verify Market`, "Lieu" `Lille`, the 6 segments of the group "Dates" (year, month, day of the start, then of the end), press "Créer l'événement". `await dialog.getByRole('button', { name: "Créer l'événement" }).click()`. Toast "Événement « Verify Market » créé." and the event in "À venir".
- **Open it from the link.** `await page.goto('/events?new')`. The same dialog opens at once; "Annuler" leaves.
- **Edit.** Open "Verify Market" from the list, press "Modifier", change "Nom" to `Verify Market 2` and "Jours de marge avant l'événement" to `2`. `await dialog.getByRole('button', { name: 'Enregistrer' }).click()`. Toast "Événement « Verify Market 2 » mis à jour." and the new title.
- **Add an expense.** "Ajouter une dépense", "Libellé" `Stand verify`, "Montant" `120`, switch "Répartir sur plusieurs événements", "Nombre d'événements" `2`. `await dialog.getByRole('button', { name: 'Ajouter la dépense' }).click()`. Toast "Dépense « Stand verify » ajoutée." and a row in "Dépenses".
- **Edit the expense.** `await page.getByRole('button', { name: 'Modifier Stand verify' }).click()`, "Montant" `150`, "Enregistrer". Toast "Dépense « Stand verify » modifiée."
- **Add a donation.** `getByRole('button', { name: 'Plus', exact: true })` then `getByRole('menuitem', { name: 'Ajouter un don' })`, "Montant" `25`, "Libellé" `Boîte à dons verify`, "Ajouter le don". Toast "Don de 25,00 € ajouté." and a row in "Dons".
- **Tick an order.** On "Marché des créateurs", the « Plus » menu item "Vérifier les commandes" (`getByRole('menuitem', { name: 'Vérifier les commandes' })`), then `await tick.click()` on the first unticked "Commande {réf} vérifiée". The tick stays after a reload and the progress counts it.
- **Save a stock check.** Link "Faire l'inventaire", type one unit less than "Stock attendu" in the first row with stock, `await page.getByRole('button', { name: "Enregistrer l'inventaire" }).click()`. Toast "Inventaire enregistré : 1 article compté." and back on the event, whose banner "Commande manquante probable" now counts that unit.
- **Classer l'écart.** In the banner, the first line's "Classer l'écart", then "Classer l'écart" in the confirm box. Toast "Écart de « … » classé." and the line leaves the banner.
- **A classed line comes back.** Deleting an order placed after the inventory that explained units of a classed line (« Orders » page, delete icon of that order) puts those units back in the banner as « Commande manquante probable » on that event, and the line can be classed again.
- **Answer an application.** `steps/events.mjs` creates "Verify Application" kept by month, to apply: press "J'ai candidaté", then "Accepté", give the exact days, "Confirmer l'événement".
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/events.mjs` saves shots `events-list`, `events-calendar`, `events-calendar-next`, `events-calendar-created`, `event-new-filled`, `event-created`, `event-unconfirmed-listed`, `event-applied`, `event-exact-days`, `event-confirmed`, `event-new-from-link`, `event-edit-filled`, `event-edited`, `event-expense-filled`, `event-expense-added`, `event-expense-edited`, `event-donation-filled`, `event-donation-added`, `event-order-check-before`, `event-order-check-after`, `event-stock-check-before`, `event-stock-check-after`, `event-discrepancy-before`, `event-discrepancy-after` and prints `proof:` lines (dates, ticked order, counted line). Then:
  - `verify sql "select name, location, period_start, period_end, ready_days_before from event where name like 'Verify Market%'"` returns `Verify Market 2|Lille|<today+60>|<today+61>|2`.
  - `verify sql "select label, amount_cents, shared_over_events from event_expense where label = 'Stand verify'"` returns `Stand verify|15000|2`.
  - `verify sql "select label, amount_cents from event_donation where label = 'Boîte à dons verify'"` returns `Boîte à dons verify|2500`.
  - `verify sql "select count(*) from \"order\" where checked_at is not null"` returns `1`, the order printed as `order checked`.
  - `verify sql "select l.product_name, l.expected, l.counted, l.unexplained from stock_check_line l join stock_check c on c.id = l.check_id order by c.checked_at desc, l.product_name limit 1"` returns the printed `stock check` line with `unexplained` 1 (or 0 if that line was the one dismissed).
  - `verify sql "select product_name, unexplained, dismissed_units from stock_check_line where dismissed_units > 0"` returns one row with `unexplained` 0 and `dismissed_units` above 0.

## Gotchas

- Dates in the dialog are two segmented fields: day, month, year of the start then of the end. Type year, month, day (the steps file does) or a clamped day lands wrong.
- A past-dated event lands in "Passés".
- Money and number fields commit on blur: press Tab after typing, or the save sends the old value.
- The save of the stock check leaves the page by Turbo visit; if its toast is missed, read the stored row instead.
- The missing-order banner counts every open line of the event, so "Marché des créateurs" shows the fixture's two lines before the recipe adds a third.
- Not driven: the load-failed notice (needs the events API to fail), deleting an expense or a donation, an expense shared with an earlier event ("Dépense de …"; needs a shared expense on a previous event) and a refused stock check save (needs a count the server rejects).
