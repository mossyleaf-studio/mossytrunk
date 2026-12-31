import { test } from 'node:test';
import assert from 'node:assert/strict';
import { BRIEF, VAT, forecast, learn, market, phase, shopProfit, perDayIn, resultOf } from './profit.js';

const TODAY = '2027-01-10';
const HOME = { lat: 45.76, lon: 4.84 };

const event = (more = {}) => ({
    kind: 'convention', country: 'FR', start: '2027-05-01', end: '2027-05-02', date_status: 'announced',
    attendance: 10000, price_status: 'published', stand_price: 200, for_creators: 'yes', lat: 45.76, lon: 4.84, ...more,
});

test('the starting point gives back the sales of the brief for a usual two-day event', () => {
    const result = forecast(event(), learn({}), market([]));

    assert.equal(Math.round(result.sales), 2300);
    assert.equal(result.profit, result.sales * (1 - BRIEF.urssaf - BRIEF.costRate) - 200);
});

test('past events replace the starting point, by their median', () => {
    const past = [1000, 3000, 9000].map((sales) => ({ kind: 'convention', days: 2, attendance: 10000, sales, costs: sales / 5 }));
    const figures = learn({ past });

    assert.equal(Math.round(forecast(event(), figures, market([])).sales), 3000);
    assert.equal(figures.costRate, 0.2);
    assert.equal(figures.from, 3);
});

test('a bigger crowd sells more, but less than in proportion', () => {
    const usual = forecast(event(), learn({}), market([])).sales;
    const bigger = forecast(event({ attendance: 20000 }), learn({}), market([])).sales;

    assert.ok(bigger > usual && bigger < 2 * usual);
});

test('an unpublished stand price is never shown as known, and the ranking uses the median of the kind', () => {
    const unknown = event({ stand_price: null, price_status: 'not_published' });
    const others = [100, 300, 500].map((stand_price) => event({ stand_price }));
    const result = forecast(unknown, learn({}), market(others));

    assert.equal(result.standKnown, false);
    assert.equal(result.stand, 300);
    assert.equal(result.standWorth, result.profit + 300);
});

test('a free stand costs nothing', () => {
    const result = forecast(event({ stand_price: null, price_status: 'free' }), learn({}), market([event()]));

    assert.equal(result.stand, 0);
    assert.equal(result.standKnown, true);
});

test('travel is left out and flagged until the home town is given, then counted both ways with nights when far', () => {
    const paris = event({ lat: 48.85, lon: 2.35 });

    assert.equal(forecast(paris, learn({}), market([])).travel, null);
    const near = forecast(event(), learn({ home: HOME }), market([]));
    const far = forecast(paris, learn({ home: HOME, km: 0.5, night: 80 }), market([]));
    assert.equal(near.travel, 0);
    assert.ok(far.km > 450 && far.km < 560);
    assert.equal(Math.round(far.travel), Math.round(far.km * 2 * 0.5 + 2 * 80));
});

test('VAT is taken off the takings abroad and never in France, and URSSAF counts only what is left', () => {
    const figures = learn({});
    const french = forecast(event(), figures, market([]));
    const belgian = forecast(event({ country: 'BE' }), figures, market([]));

    assert.equal(french.vat, 0);
    assert.equal(Math.round(belgian.vat), Math.round(belgian.sales - belgian.sales / 1.21));
    assert.equal(Math.round(belgian.urssaf), Math.round((belgian.sales - belgian.vat) * BRIEF.urssaf));
    assert.equal(Math.round(belgian.profit), Math.round(belgian.sales - belgian.vat - belgian.urssaf - belgian.sales * BRIEF.costRate - 200));
});

test('every country of the lists has its VAT rate', () => {
    assert.deepEqual(Object.keys(VAT).sort(), ['BE', 'CH', 'DE', 'ES', 'FR', 'GB', 'IT', 'LU', 'NL']);
});

test('Great Britain is reached by train, with only the way from London counted by the kilometre', () => {
    const figures = learn({ home: HOME, km: 0.5, night: 80, train: 170 });
    const london = forecast(event({ country: 'GB', lat: 51.51, lon: -0.13 }), figures, market([]));
    const brighton = forecast(event({ country: 'GB', lat: 50.83, lon: -0.14 }), figures, market([]));

    assert.equal(london.crossing, 'train');
    assert.equal(Math.round(london.travel), 170 + 2 * 80);
    assert.ok(brighton.km > 80 && brighton.km < 120);
    assert.equal(Math.round(brighton.travel), Math.round(170 + 2 * 80 + brighton.km * 2 * 0.5));
});

test('Corsica adds the ferry to the road, and the mainland has no crossing', () => {
    const figures = learn({ home: HOME, km: 0.5, night: 80, ferry: 300 });
    const bastia = forecast(event({ area: '2B', lat: 42.7, lon: 9.45 }), figures, market([]));

    assert.equal(bastia.crossing, 'ferry');
    assert.equal(Math.round(bastia.travel), Math.round(300 + 2 * 80 + bastia.km * 2 * 0.5));
    assert.equal(forecast(event(), figures, market([])).crossing, null);
});

const DONE = { name: 'Geek Fest Hiver 2026', kind: 'convention', date: '2026-05-08', days: 2, attendance: 9000, sales: 1000, costs: 150, expenses: 600 };
const geekFest = (over = {}) => event({ name: 'Geek Fest Lyon', city: 'Lyon', stand_price: null, price_status: 'not_published', ...over });

test('an event already done is counted with its own sales, goods and expenses', () => {
    const figures = learn({ home: HOME, past: [DONE], events: [geekFest()] });
    const result = forecast(geekFest(), figures, market([]));

    assert.equal(result.been, DONE);
    assert.equal(result.sales, 1000);
    assert.equal(Math.round(result.profit), Math.round(resultOf(DONE, BRIEF.urssaf)));
    assert.equal(Math.round(forecast(geekFest({ stand_price: 200 }), figures, market([])).stand), 200);
});

test('an event is recognised by its name and its season', () => {
    const been = (over, past = {}) => Boolean(forecast(geekFest(over), learn({ past: [{ ...DONE, ...past }] }), market([])).been);

    assert.ok(been());
    assert.ok(been({}, { name: 'Geek Fest Lyon' }));
    assert.ok(!been({ start: '2027-10-01', end: '2027-10-02' }));
    assert.ok(!been({ name: 'Geek Fest Sud', city: 'Nice' }, { name: 'Geek Fest Lyon' }));
    assert.ok(!been({ name: 'Marché de Noël' }, { name: 'Marché de Noël 2026' }));
    assert.ok(!been({ name: 'Manga Village' }, { name: 'Manga' }));
    assert.ok(been({ name: 'Podada' }, { name: 'PODADA 2026' }));
});

test('an unpublished stand is guessed from the share of sales that your own stands took, for the kinds you did', () => {
    const figures = learn({ home: HOME, past: [DONE], events: [geekFest()] });
    const convention = forecast(event({ name: 'Other Con', stand_price: null }), figures, market([event()]));
    const market2 = forecast(event({ name: 'Craft Day', kind: 'creators_market', stand_price: null }), figures, market([event({ kind: 'creators_market', stand_price: 90 })]));

    assert.equal(Math.round(convention.stand), Math.round(convention.sales * 0.6));
    assert.equal(convention.standShare, 0.6);
    assert.equal(market2.stand, 90);
    assert.equal(market2.standShare, null);
});

test('the range is wider when attendance is not published', () => {
    const known = forecast(event(), learn({}), market([]));
    const unknown = forecast(event({ attendance: null }), learn({}), market([event()]));

    assert.equal(Math.round(unknown.sales), Math.round(known.sales));
    assert.ok(unknown.high > known.high && unknown.low < known.low);
});

test('an event is past, closed, open, to come or to ask about', () => {
    assert.equal(phase(event({ end: '2027-01-09' }), TODAY), 'past');
    assert.equal(phase(event({ start: '2026-05-01', end: '2026-05-02', date_status: 'last_edition' }), TODAY), 'ask');
    assert.equal(phase(event({ application_closes: '2027-01-09' }), TODAY), 'closed');
    assert.equal(phase(event({ application_state: 'closed' }), TODAY), 'closed');
    assert.equal(phase(event({ application_state: 'open' }), TODAY), 'open');
    assert.equal(phase(event({ application_opens: '2027-02-01' }), TODAY), 'later');
    assert.equal(phase(event({ application_opens: '2027-01-02' }), TODAY), 'open');
    assert.equal(phase(event(), TODAY), 'ask');
});

test('thirty shops ordering three times 150 euros and five events of 2300 make about 13,000 a year', () => {
    const events = 5 * 2300 * (1 - BRIEF.urssaf - BRIEF.costRate);
    const shops = 30 * shopProfit(3 * 150, learn({}));

    assert.ok(shops > 0 && shops < 30 * 450);
    assert.ok(Math.abs(events + shops - 13000) < 2500, String(events + shops));
});

test('a market of several weeks is counted for the four days a studio can man', () => {
    const weekend = { kind: 'christmas_market', start: '2027-12-03', end: '2027-12-06' };
    const figures = learn({});
    const nothing = market([]);
    const long = forecast({ ...weekend, end: '2027-12-30' }, figures, nothing);

    assert.equal(long.days, 28);
    assert.equal(long.manned, 4);
    assert.equal(Math.round(long.sales), Math.round(forecast(weekend, figures, nothing).sales));
});

test('without a published attendance, a big town is expected to bring more people than a small one', () => {
    const event = { kind: 'creators_market', start: '2027-05-01', end: '2027-05-02' };
    const sales = (more) => forecast({ ...event, ...more }, learn({}), market([])).sales;

    assert.ok(sales({ people: 500000 }) > sales({ people: 50000 }));
    assert.ok(sales({ people: 5000 }) < sales({ people: 50000 }));
    assert.equal(sales({ people: 500000, attendance: 8000 }), sales({ attendance: 8000 }));
});

test('a past event gives its profit after charges, costs and expenses, and a yearly average per day', () => {
    const past = [
        { date: '2026-03-07', days: 2, sales: 1000, costs: 200, expenses: 172 },
        { date: '2026-10-10', days: 1, sales: 1000, costs: 200, expenses: 72 },
        { date: '2027-04-02', days: 2, sales: 2000, costs: 400, expenses: 344 },
        { date: '2027-06-01', days: 2, sales: null, costs: null, expenses: null },
    ];

    assert.equal(resultOf(past[0], 0.128), 500);
    assert.equal(Math.round(perDayIn(past, '2026', 0.128)), 367);
    assert.equal(perDayIn(past, '2027', 0.128), 500);
    assert.equal(perDayIn(past, '2028', 0.128), null);
});
