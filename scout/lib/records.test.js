import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cleanAll, cleanEvent, cleanShop, keepIds, merge, place, townName } from './records.js';

const RAW = { name: ' Marché des Lucioles ', kind: 'creators_market', city: 'Lyon', area: '69', country: 'FR', start: '2027-05-01', end: '2027-05-02', date_status: 'announced', sources: ['https://example.test/a'] };

test('a record without a name, a country or a source is dropped', () => {
    assert.equal(cleanEvent({ ...RAW, name: '' }), null);
    assert.equal(cleanEvent({ ...RAW, country: 'US' }), null);
    assert.equal(cleanEvent({ ...RAW, sources: [] }), null);
    assert.equal(cleanEvent(RAW).id, 'marche-des-lucioles-lyon');
});

test('impossible values become unknown instead of being shown', () => {
    const event = cleanEvent({ ...RAW, start: '2027-02-31', attendance: '5 000', stand_price: -4, price_status: 'published', application_url: 'javascript:alert(1)', website: 'example.test' });

    assert.equal(event.start, null);
    assert.equal(event.end, null);
    assert.equal(event.date_status, 'unknown');
    assert.equal(event.attendance, null);
    assert.equal(event.price_status, 'not_published');
    assert.equal(event.application_url, null);
    assert.equal(event.website, null);
});

test('an end before the start is dropped', () => {
    assert.equal(cleanEvent({ ...RAW, end: '2027-04-01' }).end, '2027-05-01');
});

test('two records of one event become one, keeping what each one knows and the newest dates', () => {
    const last = cleanEvent({ ...RAW, name: 'Marché des Lucioles 2026', start: '2026-05-02', end: '2026-05-03', date_status: 'last_edition', attendance: 4000, sources: ['https://example.test/b'] });
    const [event, ...rest] = merge([last, cleanEvent(RAW)]);

    assert.equal(rest.length, 0);
    assert.equal(event.start, '2027-05-01');
    assert.equal(event.date_status, 'announced');
    assert.equal(event.attendance, 4000);
    assert.deepEqual(event.sources, ['https://example.test/a', 'https://example.test/b']);
});

test('two editions announced in the same year stay two events', () => {
    const winter = cleanEvent({ ...RAW, start: '2027-12-01', end: '2027-12-02' });
    const ids = merge([cleanEvent(RAW), winter]).map(({ id }) => id);

    assert.deepEqual(ids, ['marche-des-lucioles-lyon', 'marche-des-lucioles-lyon-2027-12']);
});

test('one event under two spellings becomes one, two events in one town stay two', () => {
    const named = (name) => cleanEvent({ ...RAW, name });

    assert.equal(merge([named('Grand Marché des Lucioles'), named('Marché des Lucioles')]).length, 2);
    assert.equal(merge([named('Festival Lucioles et Lanternes'), named('Lucioles et Lanternes 2027')]).length, 1);
    assert.equal(merge([named('Marché de Noël'), named('Marché des Lucioles')]).length, 2);
});

test('a town is placed by its name, then by its area', () => {
    const towns = [{ country: 'FR', name: 'Lyon', altName: '', population: 500000, loc: { coordinates: [4.84, 45.76] } }];
    const placed = place([cleanEvent(RAW), cleanEvent({ ...RAW, city: 'Hameau Perdu' }), cleanEvent({ ...RAW, city: 'Nulle Part', area: '01' })], towns);

    assert.deepEqual(placed.map(({ lat, near }) => [lat, near]), [[45.76, undefined], [45.76, true], [null, undefined]]);
});

test('a town known with its area wins over a larger namesake elsewhere, and is not used outside that area', () => {
    const towns = [
        { country: 'FR', name: 'Merville', altName: '', population: 9000, loc: { coordinates: [2.64, 50.64] } },
        { country: 'FR', area: '31', name: 'Merville', altName: '', population: 5000, loc: { coordinates: [1.3, 43.72] } },
        { country: 'FR', area: '14', name: 'Vaucelles', altName: '', population: 200, loc: { coordinates: [-0.7, 49.3] } },
    ];
    const lat = (city, area) => place([cleanEvent({ ...RAW, city, area })], towns)[0].lat;

    assert.deepEqual([lat('Merville', '31'), lat('Merville', '59'), lat('Vaucelles', '14'), lat('Vaucelles', '59')], [43.72, 50.64, 49.3, null]);
});

test('a town that the list of towns lacks counts as a village, no town at all counts as unknown', () => {
    const towns = [{ country: 'FR', name: 'Lyon', altName: '', population: 500000, loc: { coordinates: [4.84, 45.76] } }];
    const people = (city) => place([cleanEvent({ ...RAW, city })], towns)[0].people;

    assert.deepEqual([people('Lyon'), people('Hameau Perdu'), people(null)], [500000, 1000, null]);
});

test('a closed or dropped record takes its older copies with it, and a fit outside 0 to 100 is brought back', () => {
    const shop = { name: 'La Loutre', city: 'Lyon', country: 'FR', kind: 'gift_shop', fit: 140, pick: ['sticker', 'car'], sources: ['https://example.test/a'], open_status: 'open' };

    assert.deepEqual(merge([cleanShop(shop), cleanShop({ ...shop, open_status: 'closed', checked: '2026-12-31' })]), []);
    assert.deepEqual(merge([cleanEvent(RAW), cleanEvent({ ...RAW, start: '2026-05-02', drop: 'ended for good', checked: '2026-12-31' })]), []);
    assert.equal(merge([cleanEvent({ ...RAW, drop: 'not found' }), cleanEvent({ ...RAW, checked: '2026-12-31' })]).length, 1);
    assert.equal(cleanShop(shop).fit, 100);
    assert.deepEqual(cleanShop(shop).pick, ['sticker']);
});

test('a record found again keeps the id the owner notes hang on, even when its name is written another way', () => {
    const before = [{ ...cleanEvent(RAW), id: 'old-id' }];
    const [again, other] = keepIds([cleanEvent({ ...RAW, name: 'Le marché des lucioles' }), cleanEvent({ ...RAW, name: 'Salon du bois', city: 'Nantes' })], before);

    assert.equal(again.id, 'old-id');
    assert.equal(other.id, 'salon-du-bois-nantes');
});

test('a contact that only repeats the town is no contact, and a town has one name in every language', () => {
    assert.equal(cleanEvent({ ...RAW, contact: 'Lyon' }).contact, null);
    assert.equal(townName('Bruxelles'), townName('Brussels'));
    assert.equal(townName('Geneva'), townName('Genève'));
    assert.equal(townName('Donostia-San Sebastián'), townName('Donostia / San Sebastián'));
});

test('of two records checked on the same day, the one read last wins', () => {
    const shop = { name: 'La Noisette', city: 'Metz', area: '57', country: 'FR', kind: 'gift_shop', sources: ['https://example.test/n'], checked: '2026-12-31' };
    const fits = (...values) => merge(values.map((fit) => cleanShop({ ...shop, fit })))[0].fit;

    assert.equal(fits(40, 70), 70);
    assert.equal(fits(70, 40), 40);
    assert.equal(fits(40, 55, 70), 70);
});

test('a value reported as wrong is removed from every record of the event, and only that value', () => {
    const old = { ...RAW, application_closes: '2027-01-31', checked: '2026-12-01' };
    const report = { ...RAW, start: null, end: null, date_status: 'unknown', wrong: { start: '2027-05-01', application_closes: '2027-01-31' }, checked: '2026-12-31' };
    const [event, ...rest] = merge(cleanAll([old, report], cleanEvent));

    assert.deepEqual(rest, []);
    assert.deepEqual([event.start, event.end, event.date_status, event.application_closes], [null, null, 'unknown', null]);

    const [later] = merge(cleanAll([old, report, { ...RAW, start: '2027-06-05', end: null, checked: '2027-01-07' }], cleanEvent));
    assert.equal(later.start, '2027-06-05');

    const elsewhere = { ...old, city: 'Nantes' };
    assert.equal(merge(cleanAll([elsewhere, report], cleanEvent)).find(({ city }) => city === 'Nantes').application_closes, '2027-01-31');
});

test('a listing whose terms forbid copying is no source', () => {
    const fair = { name: 'Fair', city: 'Lille', country: 'FR' };
    assert.equal(cleanEvent({ ...fair, sources: ['https://www.les-echoppes.fr/marche/fair'] }), null);
    assert.deepEqual(cleanEvent({ ...fair, sources: ['https://www.les-echoppes.fr/marche/fair', 'https://fair.example/'] }).sources, ['https://fair.example/']);
});
