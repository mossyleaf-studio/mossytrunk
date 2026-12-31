# Scout

Two static pages, apart from MossyTrunk:

- **The scout** (`page/`): conventions and maker markets in France and nearby, ranked by expected profit, each with its application ready to copy; shops whose style fits, each with a message ready to copy.
- **The trade catalogue** (`trade/`): the page a shop opens from its message. It shows the products chosen for that shop and prepares an order text.

Neither page sends anything: applications, messages and orders are copied, then sent by hand.

## Run it

```bash
npm test
node bin/build.js sample /tmp/scout
node bin/build-trade.js /tmp/scout-trade
python3 -m http.server -d /tmp/scout 8000
```

`build.js` takes the folder of collected records, the output folder and, optionally, the folder of the [`all-the-cities`](https://www.npmjs.com/package/all-the-cities) npm package. Without that package no place is located, so the travel cost is left out. Two files in `<folder>` complete it, because it lacks most villages: `communes.json`, the official list of French towns, and `places.json`, places abroad added by hand as `[{"country": "BE", "name": "Lasne", "loc": {"coordinates": [4.484, 50.686]}}]`. The build prints the towns it did not find: add them there.

```bash
curl "https://geo.api.gouv.fr/communes?fields=nom,codeDepartement,centre,population" -o <folder>/communes.json
```

`TRADE_URL` is the address of the trade catalogue, put in the messages to shops.

Run it again on the same output folder: it reads the previous lists there to keep each record's address, so statuses and notes stay on the right event or shop.

## Data

`<folder>/events/*.jsonl` and `<folder>/shops/*.jsonl` hold one record per line, with the fields listed in `collect/`. Later and better-documented records win when two describe the same event or shop. A record with `"drop": "reason"`, or a shop that has closed, takes its older copies off the list. `"wrong": {"start": "2027-05-08"}` removes that value, and only that one, from the older copies. `sample/` is made up. The real lists, sales and contacts are never committed: this repository is public.

`collect/` holds the briefs given to the agents that search: `rules.md` for all of them, then `events.md` or `shops.md`. They read pages with `node bin/read.js <https address>`, which follows each site's `robots.txt` and waits between two pages of one site.

`photos.json`, beside the trade page, maps a product id to its picture (`photos/<id>.webp`). Without it the page shows no picture. `first: true` in `trade/catalogue.js` puts a design in the suggested first order.

## Hidden check

```bash
node bin/score.js <hidden folder> <built folder> <collected folder>/checks.json
```

The hidden folder holds `truth-events*.jsonl` and `truth-shops*.jsonl`, written by people or agents who take no part in the search and kept away from those who do. The command prints totals only. Build again afterwards to show them in the page.

## How the profit is worked out

`lib/profit.js`: with no past event entered, every estimate starts from the average sales per event of the brief, adjusted for days, kind and attendance. Past events replace that average with the middle of their real sales, as soon as there is one. Goods, URSSAF, stand, travel and nights are then taken off.

- An event already done, recognised by its name and season, is counted with its own sales, goods and expenses.
- **VAT**: none in France (small-business exemption). Abroad, sales are counted with the local VAT inside (`VAT`), and URSSAF on what is left. Stand prices are counted with VAT, since it cannot be reclaimed.
- **Travel**: by car from the home town, with nights away beyond a day trip. Great Britain adds a train ticket to London and counts the kilometres from there; Corsica adds the ferry, whose fare is typed in "Your figures".
- **British events** are collected but not shown (`HIDDEN_COUNTRIES` in `page/events.js`): nobody on the stand may legally sell in the United Kingdom.
- An unpublished stand price is shown as such and replaced, in the sum only, by the share of sales that your own stands took at events of that kind, or by the usual price of similar events when there is none.

## Favourites and hidden records

The star and the Hide button of an event or shop put it in the Favourites or Hidden list (`lib/marks.js`). A record carries one mark at a time: hiding a favourite takes its star off. A hidden record leaves the main list and the closing-soon list, never the data, and its status still counts in the totals.

## Limits

- Statuses, notes and figures are kept in the page's own database on claude.ai. Elsewhere they last until the page is closed.
- Shops pay the full website price, with no minimum order: `TERMS` in `trade/catalogue.js`. `BRIEF.wholesale` in `lib/profit.js` and the sentence in `page/figures.js` repeat it.
- Only original designs are in `PRODUCTS`. A design based on a licensed character must not be added.
