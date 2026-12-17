# Markets and fairs

An event is a market or fair with dates, expenses, donations, a preparation margin, a sales target and a result report. Orders, order checks and stock checks hang on it.

## Sub-features

- `load-failed`: when the events fail to load, a red notice "Impossible de charger la liste." with the reason and a "Réessayer" button replaces both cards, never "Aucun événement à venir.".
- `list-upcoming`: card "À venir": each event with "dans N jours" or "En cours", "Dépenses engagées", "Résultat"; empty "Aucun événement à venir. Créez-en un pour y rattacher des commandes."
- `list-past`: card "Passés": sortable table Événement, Date, Jours, Commandes, CA, Dépenses, Résultat, Marge (share kept bar), Par jour; icon "Commande manquante probable (N)".
- `new`: button "Nouveau marché ou salon": Nom, Lieu, Dates (range), Préparation (days before; empty keeps the workshop margin), "Créer l'événement"; toast "Événement « … » créé."
- `new-from-link`: `/events?new` opens the dialog directly (the dashboard's "Créer un événement").
- `detail`: `/events/{id}`: header with place and dates; buttons "Modifier", "Ajouter un don", "Ajouter une dépense" and the links "Vérifier les commandes" and "Faire l'inventaire".
- `edit`: dialog "Modifier l'événement" with the same fields.
- `preparation`: card "Préparation": "Prêt le {jour}", "Sorties", "Réassorts", "Préparer un réassort", "Rien à préparer pour cet événement pour l'instant."
- `report`: an upcoming event without orders shows "Dépenses engagées" (amount, "Pas encore de ventes…") instead; otherwise receipt "Résultat": Chiffre d'affaires, Coût d'achat, Dépenses, Fournitures, Frais des canaux, Fournitures consommées (inventaire), Dons reçus; "Ventes brutes", "Remises accordées", "{n} commandes", link "Voir les commandes".
- `target`: card "Objectif de ventes": Par jour, Sur l'événement, "Ventes médianes par jour", Déjà vendu, Reste à vendre, "Objectif atteint", or "Objectif hors d'atteinte".
- `recap`: sold items by type, checkbox "Afficher le détail des articles", "Coût d'achat inconnu (0 €)".
- `expenses`: table "Dépenses" (Libellé, Montant, Actions, Total); "Ajouter une dépense" (Libellé "Stand, train, hôtel…", Montant, switch "Répartir sur plusieurs événements" with Nombre d'événements / Jusqu'au); edit and delete per row; "partagée sur N événements".
- `donations`: table "Dons"; "Ajouter un don" (Montant, Libellé); delete per row.
- `discrepancies`: banner "Commande manquante probable : N article (≈ montant de ventes)" with the lines and "Classer l'écart" (a confirm box "Classer l’écart", buttons "Annuler" and "Classer"); the fixture's "Marché des créateurs" shows it.
- `order-check`: `/events/{id}/check` "Vérification des commandes": progress "Commandes vérifiées" (x / y), switch "Seulement les commandes à vérifier", one row per order with a tick "Commande {réf} vérifiée", "Remboursée", "Produit inconnu", "Arrêter pour l'instant", "Passer à l'inventaire", "Retour à l'événement", "Plus aucune commande à vérifier."
- `stock-check`: `/events/{id}/stock-check` "Inventaire": search, switch "Seulement les articles vendus à l'événement (et les fournitures)", table Article, Vendus à l'événement, Stock attendu, Compté, Écart, "OK", "{n} articles comptés", "Enregistrer l'inventaire" (a refused save shows an error toast and the page stays on the count; the counts typed are kept in the browser per event and restored on reload until a save succeeds; the save button stays disabled after a success).
- `back`: link "← Marchés & salons".

## How to get to it (user POV)

- Menu "Marchés & salons"; a row or a name link in either card; the dashboard's event bars; an order's event link.
- "Vérifier les commandes" and "Faire l'inventaire" are buttons on the event page; "Prêt le…" and the restock button only when preparation applies.
- The target card shows only on an event not yet past with expenses, and its history needs past events with sales; the missing-order banner needs a stock check that found fewer items than expected.

## Driving it with verify

- `steps/create-event.mjs` creates "Verify Market" (Lille, 20-21 March 2027); stored: `verify sql "select name, location, period_start, period_end from event where name = 'Verify Market'"`.
- Handles: heading "Marchés & salons", dialog "Nouveau marché ou salon", labels "Nom" and "Lieu", group "Dates" (6 spinbuttons), buttons by the labels above.
- Tour: both lists, the new-event dialog, "Salon fantastique" (assert heading "Préparation", links "Vérifier les commandes" and "Faire l'inventaire"; dialogs "Modifier l'événement", add expense, add donation, "Préparer un réassort", button "Modifier le réassort"), "Marché des créateurs" (heading "Résultat", the "Chiffre d'affaires" row, the "Classer l'écart" confirm, "Modifier Emplacement" expense dialog), then `<event>/check` ("Vérification des commandes") and `<event>/stock-check` ("Inventaire" with "Enregistrer l'inventaire"). Every dialog is opened, screenshotted and closed.

## Gotchas

- Dates in the dialog are two segmented fields: day, month, year of the start then of the end.
- A past-dated event lands in "Passés".
- Not driven to the end: edit, expense and donation saves, sharing an expense, the stock check save, ticking orders.
