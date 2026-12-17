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

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- The planning card, the warning links, the year select and the months toggle each depend on the data and the date: `steps/dashboard.mjs` prints `skip:` for the ones this data does not offer (see Gotchas).

- **Read the page.** Open `/dashboard`. `await page.goto('/dashboard')`. Heading "Carnet de bord", receipt "Résultat {année}" (`page.getByRole('region', { name: /^Résultat \d{4}$/ })`) with its lines, "{n} commandes sur {m} événements", "Résultat par mois", "Marchés & salons de l'année", "Meilleures ventes" with "Produits" and "Types", "Détail par mois".
- **Warning links.** Click "Voir les produits sans coût d'achat", then "Voir les produits à réapprovisionner". `await page.getByRole('link', { name: "Voir les produits sans coût d'achat" }).click()`. The URL is `/products?purchase-price=missing` (then `/products?stock=low`) under heading "Produits".
- **Year.** Open "Année" and pick the oldest year, then the first. `await page.getByRole('combobox', { name: 'Année' }).click()` then `await page.getByRole('option', { name: '<year>' }).click()`; `await choose(year, '<current year>')` to return. The receipt title and every block follow the year.
- **Chart tooltip.** Hover the first month of "Résultat par mois". `await page.getByRole('figure', { name: 'Résultat par mois' }).getByRole('listitem').first().hover()`. A tooltip shows the month, "CA {montant}" and "Résultat {montant}".
- **Months toggle.** Click "Afficher les 12 mois", then "Masquer les mois sans activité". `await page.getByRole('button', { name: /^Afficher les \d+ mois$/ }).click()`. The table grows by the empty months, then shrinks back.
- **Planning card tick.** In the card "Planning" tick the first row. `await page.getByRole('region', { name: 'Planning', exact: true }).getByRole('listitem').first().getByRole('checkbox').click()`. One `PUT /api/restocks/<id>/ordered` (a restock, checkbox "Commandé") or `PUT /api/releases/<id>/steps` (a release step) answers 2xx and the row leaves the card, which disappears with its last row. "Voir le planning" links to `/planning`.
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/dashboard.mjs` saves shots `dashboard`, `warning-purchase-price`, `warning-stock`, `chart-tooltip`, `months-all`, `planning-card`, `planning-card-ticked` (and `year-<année>` when several years exist) and prints `proof:` lines with the receipt text. Then:
  - `verify sql "select sum(total_cents) from \"order\" where status = 'open' and extract(year from placed_at at time zone 'Europe/Paris') = extract(year from now() at time zone 'Europe/Paris')"` returns the cents behind the receipt's "Chiffre d'affaires" (a `1 234,56 €` line is `123456`).
  - `verify sql "select count(*) from product where workspace_id = (select id from workspace where name = 'Atelier Mousse') and buying_price_cents = 0"` returns N of the warning "N produits n'ont jamais été achetés".
  - After a restock tick: `verify sql "select note, ordered_on from restock order by note"` shows `ordered_on` set (today) on the ticked row only; after a release tick: `verify sql "select steps from release_plan"` shows `"done":true` on the ticked step.
  - End with `verify reset` (a tick is saved, and the dashboard has no untick).

## Gotchas

- Fixture dates move with today: the data starts about 110 days back, so the current year is the only one until the run happens in the first months of a year. Then "Année" offers one year and "Comparaison des années" is absent: the year switch and the comparison are not driven (missing precondition: orders in two calendar years; place an order dated last year with the "Nouvelle commande" recipe of `orders.md`, or run in January to April).
- The planning card shows only a late or this-week task. The fixture's restocks and release steps hang on "Salon fantastique" (in 20 days) and fall due about a week ahead, so the card is absent on most days and the tick is skipped (missing precondition: a due task; use "Préparer un réassort" on that event with a lead time of 20 days or more, so its order-by day is already past (planning.md), then run this journey).
- The warnings depend on stock and prices: when neither shows, the links are skipped.
- The empty-workspace welcome ("Pas encore de ventes", "Créer un événement") is driven in `steps/sign-in.mjs` (a new account with an email claim). `VERIFY_ACCOUNT=<new name>` fails to sign in: no `claims` are typed, so no email.
- Not driven: the labels shown only above 0 ("Fournitures", "Fournitures consommées (inventaire)", "Frais des canaux", "Dons reçus"), the event bars' links, "Comparaison des années".
