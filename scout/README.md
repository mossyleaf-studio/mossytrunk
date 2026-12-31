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

`build.js` takes the folder of collected records, the output folder and, optionally, the folder of the [`all-the-cities`](https://www.npmjs.com/package/all-the-cities) npm package. Without that package no place is located, so the travel cost is left out. `TRADE_URL` is the address of the trade catalogue, put in the messages to shops.

Run it again on the same output folder: it reads the previous lists there to keep each record's address, so statuses and notes stay on the right event or shop.

## Data

`<folder>/events/*.jsonl` and `<folder>/shops/*.jsonl` hold one record per line, with the fields listed in `collect/`. Later and better-documented records win when two describe the same event or shop. `sample/` is made up. The real lists, sales and contacts are never committed: this repository is public.

`collect/` holds the four briefs given to the agents that search: find events, find shops, check events, check shops.

`photos.json`, beside the trade page, maps a product id to its picture. Without it the page shows no picture.

## How the profit is worked out

`lib/profit.js`: with no past event entered, every estimate starts from the average sales per event of the brief, adjusted for days, kind and attendance. Past events replace that average with the middle of their real sales, as soon as there is one. Goods, URSSAF, stand, travel and nights are then taken off. An unpublished stand price is shown as such and replaced, in the sum only, by the usual price of similar events.

## Limits

- Statuses, notes and figures are kept in the page's own database on claude.ai. Elsewhere they last until the page is closed.
- Trade prices are drafts, half the shop price, until `TERMS` in `trade/catalogue.js` is confirmed.
- Only original designs are in `PRODUCTS`. A design based on a licensed character must not be added.
