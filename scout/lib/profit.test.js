import { test } from 'node:test';
import assert from 'node:assert/strict';
import { BRIEF, forecast, learn, market, phase, shopProfit, perDayIn, resultOf } from './profit.js';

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
