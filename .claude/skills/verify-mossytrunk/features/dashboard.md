# Carnet de bord (dashboard)

The yearly overview of the business: result, months, events, best sellers and what is due in the planning.

## Sub-features

- `year`: select "Année" (the years that have data); everything below follows it.
- `planning-card`: card "Planning" with the pending tasks that are late or due this week (date, task, release or event it belongs to, own status "En retard", "En cours", "À venir" or "En attente", tick box; restocks with "Passer la commande"); hidden when nothing is due and the link "Voir le planning".
- `welcome`: empty workspace: "Pas encore de ventes" with "Créer un événement" (goes to `/events?new`).
- `check-no-cost`: warning "N produits n'ont jamais été achetés…" with "Voir les produits sans coût d'achat" (`/products?purchase-price=missing`).
- `check-stock`: warnings "stock négatif" and "seuil de stock bas" with "Voir les produits à réapprovisionner" (`/products?stock=low`).
- `receipt`: receipt-style card "Résultat {année}": Chiffre d'affaires, Coût d'achat, Dépenses, URSSAF (12,8 %), and the result; "Fournitures", "Fournitures consommées (inventaire)", "Frais des canaux" and "+ Dons reçus" only when above 0.
- `summary`: "{n} commandes sur {m} événements".
- `by-month`: bar chart "Résultat par mois" with a hover tooltip (CA, Résultat).
- `by-event`: "Marchés & salons de l'année", bars "du meilleur au moins bon", each a link to the event; empty: "Aucun événement en {année}."
- `best-sellers`: "Meilleures ventes": two lists side by side, "Produits" and "Types", each with units sold and amount; empty "Aucune vente en {année}."
- `monthly-detail`: table "Détail par mois" (Commandes, CA, Coût d'achat, Frais de vente, Dépenses, URSSAF, Résultat; footer row "Total") with "Afficher les N mois" / "Masquer les mois sans activité" (only when some months had no activity); note on how expenses are counted.
- `year-comparison`: "Comparaison des années", only when more than one year has data.

## How to get to it (user POV)

- Menu "Carnet de bord", the logo, or `/` and `/dashboard` after sign-in.
- The warning links lead to filtered product lists; the event bars lead to the event page; "Voir le planning" to `/planning`.
- "Créer un événement" shows only on an empty workspace; the comparison only with several years.

## Driving it with verify

- Tour: open `/dashboard`, assert the heading, the receipt title "Résultat {année}", "Détail par mois", "Meilleures ventes" and "Types", expand the monthly table with "Afficher les N mois" when present; screenshots.
- Handles: heading "Carnet de bord", combobox "Année", button "Afficher les N mois" (absent when every month has activity), link "Voir le planning".
- Observable: figures match `verify sql` totals (sum of `order.total_cents` for the year).

## Gotchas

- Fixture dates move with today; the current year may show only recent months.
- Not driven: the empty-workspace welcome block (needs a new account with no data: `VERIFY_ACCOUNT=<new name>`), tooltip contents, the year select's other years, the planning card tick.
