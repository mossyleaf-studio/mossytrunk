import { test } from 'node:test';
import assert from 'node:assert/strict';
import { scoreEvents, scoreShops } from './score.js';

const EVENT = { id: 'a', name: 'Marché des Lucioles', city: 'Lyon', country: 'FR', website: 'https://lucioles.test/', start: '2027-05-01', date_status: 'announced', price_status: 'published', stand_price: 100, application_url: 'https://lucioles.test/exposer', contact: null };
const TRUTH = { name: 'Le Marché des Lucioles 2027', city: 'Lyon', country: 'FR', start: '2027-05-01', date_status: 'announced', stand_price: 105, stand_price_status: 'published', application_urls: ['https://www.lucioles.test/exposer/'], sources: ['https://lucioles.test/'], sure: 'yes' };
const rights = (lines) => lines.map(({ right, of }) => [right, of]);

test('an event that agrees with the answer key is right on every line', () => {
    assert.deepEqual(rights(scoreEvents([TRUTH], [EVENT])), [[1, 1], [1, 1], [1, 1], [1, 1]]);
});

test('a missing event is only counted as missing, a wrong date, price or link as wrong', () => {
    assert.deepEqual(rights(scoreEvents([{ ...TRUTH, name: 'Salon du Hibou' }], [EVENT])), [[0, 1], [0, 0], [0, 0], [0, 0]]);
    assert.deepEqual(rights(scoreEvents([TRUTH], [{ ...EVENT, start: '2027-05-08', stand_price: 200, application_url: 'https://elsewhere.test/' }])), [[1, 1], [0, 1], [0, 1], [0, 1]]);
});

test('saying that nothing is published is right when the answer key says so', () => {
    const truth = { ...TRUTH, start: null, date_status: 'not_announced', stand_price: null, stand_price_status: 'not_published', application_urls: [] };
    const event = { ...EVENT, start: '2026-05-01', date_status: 'last_edition', stand_price: null, price_status: 'not_published', application_url: null };

    assert.deepEqual(rights(scoreEvents([truth], [event])), [[1, 1], [1, 1], [1, 1], [0, 0]]);
    assert.deepEqual(rights(scoreEvents([{ ...truth, sure: 'no', stand_price_status: 'not_found' }], [event])), [[1, 1], [0, 0], [0, 0], [0, 0]]);
});

test('an event under another name is found by its own site, not by a site many events share', () => {
    assert.equal(scoreEvents([{ ...TRUTH, name: 'Les Lucioles de Lyon', city: 'Villeurbanne' }], [EVENT])[0].right, 1);
    assert.equal(scoreEvents([{ ...TRUTH, name: 'Salon du Hibou des Lucioles', city: 'Nice' }], [EVENT, { ...EVENT, id: 'b', name: 'Foire du Lac' }])[0].right, 0);
});

test('a shop is right when its score falls on the side of its label, and a shop taken off the list counts as no', () => {
    const shops = [{ name: 'Papier Lune', city: 'Lille', fit: 80 }, { name: 'Le Grenier', city: 'Lille', fit: 70 }];
    const labels = [{ name: 'Papier Lune', city: 'Lille', fits: 'yes' }, { name: 'Le Grenier', city: 'Lille', fits: 'no' }, { name: 'Fermée', city: 'Lyon', fits: 'no' }, { name: 'Brume', city: 'Lyon', fits: 'cannot_tell' }];

    assert.deepEqual(rights(scoreShops(labels, shops)), [[2, 3], [1, 2], [1, 1]]);
});
