# Carnet de bord (dashboard)

The yearly overview of the business: result, months, events, best sellers and what is due in the planning.

## Sub-features

- `year`: select "Année" (the years that have data); everything below follows it.
- `todo-card`: card "À traiter", one row per thing to handle (icon, sentence, muted context, link on the right), hidden when it has no row: first "n élément(s) en retard de plus de 3 jours · à cocher ou à replanifier" ("Voir le planning") when work is overdue (planning.md, driven by `steps/planning.mjs`), then up to 3 pending planning tasks late or due this week (a commission's work included, with "Voir la commande →"), late first (a step reads "{tâche}", "En retard · {création} → {événement} · il y a 2 j" with the link "Voir le planning"; a restock reads "Commander chez {fournisseur}" with "Passer la commande"), then "{n} autres étapes à traiter" past the third, then the two rows below. No tick box: ticking is done on the planning and the event page.
- `welcome`: empty workspace: "Pas encore de ventes" with "Créer un événement" (goes to `/events?new`).
- `check-no-cost`: one row per kind of "À traiter", "N articles sans coût d'achat · le résultat est surestimé" with "Voir les articles sans coût d'achat" (`/products?purchase-price=missing`) and "N fournitures sans coût d'achat" with "Voir les fournitures sans coût d'achat" (`/products?purchase-price=missing&kind=supply`); a kind with none has no row.
- `check-stock`: one row per kind of "À traiter", "N stock négatif, M stock bas · Articles" with "Voir les articles à réapprovisionner" (`/products?stock=low`), and the same for "Fournitures" with "Voir les fournitures à réapprovisionner" (`/products?stock=low&kind=supply`).
- `receipt`: receipt-style card "Résultat {année}": Ventes, Coût d'achat, Dépenses, URSSAF (the year's rate from Paramètres), and the result. When a commission was paid in the year, two groups with a "Sous-total" each: "Ventes de produits", then "Commissions" (Commissions, Cotisations artiste-auteur with its rate), and "{n} commission(s)" under the orders and events. "Fournitures", "Fournitures consommées (inventaire)", "Frais des canaux" and "+ Dons reçus" only when above 0.
- `summary`: "{n} commandes sur {m} événements".
- `by-month`: bar chart "Résultat par mois" with a hover tooltip (CA, Résultat); amounts and month names are written vertically when the month columns are narrow (phone). Choosing another year moves each bar and its amount to the new value, all together and through the zero line when a gain becomes a loss (at once with « reduce motion », and nothing moves when the page opens).
- `by-event`: "Marchés & salons de l'année", table Événement (a link, with its date and the bar of the share kept), Résultat, "du meilleur au moins bon"; empty: "Aucun événement en {année}."
- `best-sellers`: "Meilleures ventes": two lists side by side, "Produits" and "Catégories", each with units sold and amount; empty "Aucune vente en {année}."
- `monthly-detail`: table "Détail par mois" (Commandes, CA, Coût d'achat, Frais de vente, Dépenses, URSSAF, Résultat; footer row "Total") with "Afficher les N mois" / "Masquer les mois sans activité" (only when some months had no activity); note on how expenses are counted.
- `year-comparison`: "Comparaison des années", only when more than one year has data.

## How to get to it (user POV)

- Menu "Carnet de bord", the logo, or `/` and `/dashboard` after sign-in.
- The card's links lead to filtered product lists; the event bars lead to the event page; "Voir le planning" to `/planning`.
- "Créer un événement" shows only on an empty workspace; the comparison only with several years.

## Driving it with verify

Preconditions:

- Stack healthy (`verify doctor` ok), fixtures just loaded (`verify reset`), signed in as `demo`.
- The to-do card, its links, the year select and the months toggle each depend on the data and the date: `steps/dashboard.mjs` prints `skip:` for the ones this data does not offer (see Gotchas).

- **Read the page.** Open `/dashboard`. `await page.goto('/dashboard')`. Heading "Carnet de bord", receipt "Résultat {année}" (`page.getByRole('region', { name: /^Résultat \d{4}$/ })`) with its lines, "{n} commandes sur {m} événements", "Résultat par mois", "Marchés & salons de l'année", "Meilleures ventes" with "Produits" and "Catégories", "Détail par mois".
- **Warning links.** Click "Voir les articles sans coût d'achat", "Voir les fournitures sans coût d'achat", "Voir les articles à réapprovisionner", then "Voir les fournitures à réapprovisionner". `await page.getByRole('link', { name: "Voir les articles sans coût d'achat" }).click()`. The URL is `/products?purchase-price=missing` (then `…&kind=supply`, `/products?stock=low`, `…&kind=supply`) under heading "Produits", and the list holds exactly the rows the count announced.
- **Year.** Open "Année" and pick the oldest year, then the first. `await page.getByRole('combobox', { name: 'Année' }).click()` then `await page.getByRole('option', { name: '<year>' }).click()`; `await choose(year, '<current year>')` to return. The receipt title and every block follow the year.
- **Chart tooltip.** Hover the first month of "Résultat par mois". `await page.getByRole('figure', { name: 'Résultat par mois' }).getByRole('listitem').first().hover()`. A tooltip shows the month, "CA {montant}" and "Résultat {montant}".
- **Months toggle.** Click "Afficher les 12 mois", then "Masquer les mois sans activité". `await page.getByRole('button', { name: /^Afficher les \d+ mois$/ }).click()`. The table grows by the empty months, then shrinks back.
- **To-do card.** `await page.getByRole('region', { name: 'À traiter', exact: true })` lists its rows (at most 3 planning rows, then "{n} autres étapes à traiter"), holds no checkbox, and its "Voir le planning" links go to `/planning`.
- **Proof.** `verify run .claude/skills/verify-mossytrunk/steps/dashboard.mjs` saves shots `dashboard`, `warning-purchase-price-missing`, `warning-purchase-price-missing-kind-supply`, `warning-stock-low`, `warning-stock-low-kind-supply`, `chart-tooltip`, `months-all`, `todo-card` (and `year-<année>` when several years exist) and prints `proof:` lines with the receipt text. Then:
  - `verify sql "select sum(total_cents) from \"order\" where status = 'open' and extract(year from placed_at at time zone 'Europe/Paris') = extract(year from now() at time zone 'Europe/Paris')"` returns the cents behind the receipt's "Ventes" (a `1 234,56 €` line is `123456`).
  - `verify sql "select sum(l.quantity * l.unit_price_cents) from commission c join commission_line l on l.commission_id = c.id where extract(year from c.paid_on) = extract(year from now())"` returns the cents behind "Commissions" (the fixtures hold one paid commission, 170 €, 30 days ago).
  - `verify sql "select p.kind, count(*) from product p join category c on c.id = p.category_id where p.workspace_id = (select id from workspace where name = 'Atelier Mousse') and p.buying_price_cents = 0 and p.archived_at is null and c.archived_at is null group by p.kind"` returns the N of the warnings "N articles sans coût d'achat" (`article`) and "N fournitures sans coût d'achat" (`supply`); a kind without a row has no warning.
  - The `proof:` line of the to-do card lists its rows: each late step or pending restock of `verify sql "select count(*) from restock where ordered_on is null"` is there, up to 3.

## Gotchas

- Fixture dates move with today: the data starts about 110 days back, so the current year is the only one until the run happens in the first months of a year. Then "Année" offers one year and "Comparaison des années" is absent: the year switch and the comparison are not driven (missing precondition: orders in two calendar years; place an order dated last year with the "Nouvelle commande" recipe of `orders.md`, or run in January to April).
- The to-do card shows only a late or this-week task (plus the two product rows when they apply). The fixture's restocks and release steps hang on "Salon fantastique" (in 20 days) and fall due about a week ahead, so the planning rows are absent on most days (missing precondition: a due task; use "Préparer un réassort" on that event with a lead time of 20 days or more, so its order-by day is already past (planning.md), then run this journey).
- The product rows depend on stock and prices: when neither shows, the links are skipped.
- The empty-workspace welcome ("Pas encore de ventes", "Créer un événement") is driven in `steps/sign-in.mjs` (a new account with an email claim). `VERIFY_ACCOUNT=<new name>` fails to sign in: no `claims` are typed, so no email.
- Not driven: the labels shown only above 0 ("Fournitures", "Fournitures consommées (inventaire)", "Frais des canaux", "Dons reçus"), the event bars' links, "Comparaison des années".
