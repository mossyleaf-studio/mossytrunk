# Planning

What to prepare before events and releases: restock orders to place with suppliers and release steps of designs, as dated tasks.

## Sub-features

- `page`: `/planning` "Planning" with chips "En retard · n" and "Cette semaine · n" and "Prochaine échéance : …".
- `overview`: card "Vue d'ensemble": week timeline with "Aujourd'hui"; empty "Aucun événement ni sortie à venir."
- `agenda`: card "À faire": blocks "En retard", "Cette semaine" ("Rien à faire cette semaine."), "En attente", "Plus tard"; each row ticks, shows "Pour {nom}", "J 1/3", "dans n j".
- `restock-new`: "Préparer un réassort": Fournisseur, Note, Événement, "Délai de commande (jours)", "Préparer"; toast "Réassort chez … préparé."
- `restock-row`: "Commander chez {fournisseur}", "À commander avant le …", "Pour le …", badge "En retard", "À commander" or "Commandé le …"; link "Passer la commande" opens `/supplier-orders?restock=<id>&supplier=<id>` with a prefilled supplier order; checkbox to tick it ordered by hand; edit, "Supprimer le réassort".
- `release-steps`: rows of a release plan (see designs.md) with their dates; "Fait", "En retard", "En cours", "À venir", "En attente".
- `event-prep`: the event page's "Préparation" card shows the same tasks for one event.
- `margin`: default "Marge" in Paramètres › Planning (with "Jour de repos" and default release steps), override "Jours de marge avant l'événement" per event.

## How to get to it (user POV)

- Menu "Planning"; the dashboard card "Planning" ("Voir le planning"); an event's "Préparer un réassort"; a design or collection's "Planifier la sortie".
- Tasks appear only when an upcoming event or a planned release exists.

## Driving it with verify

- Handles: heading "Planning", chips by their text, button "Préparer un réassort", dialog "Préparer un réassort".
- Tour: the page (headings "Vue d'ensemble", "À faire"), the "Préparer un réassort" dialog opened and closed. Ticks are not pressed.
- Stored: `verify sql "select count(*) from restock where workspace_id = (select id from workspace where name = 'Atelier Mousse')"`.

## Gotchas

- The fixture's "Salon fantastique" is 20 days ahead, so its tasks may be "Plus tard".
- Not driven to the end: ticking a task, placing a restock, editing or deleting.
