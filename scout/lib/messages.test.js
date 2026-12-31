import { test } from 'node:test';
import assert from 'node:assert/strict';
import { application, languageOf, orderLink, readOrderLink, shopMessage } from './messages.js';

const EVENT = {
    name: 'Marché des Lucioles', city: 'Lyon', country: 'FR', area: '69', start: '2027-05-01', end: '2027-05-02', date_status: 'announced',
    price_status: 'not_published', stand_price: null, application_closes: null,
};
const FACTS = { person: 'Camille Test', siret: '000 000 000 00000', email: 'pro@example.test', phone: '01 02 03 04 05', insurance: 'Assureur Test 123' };

test('the language follows the country and, in Belgium and Switzerland, the region', () => {
    assert.equal(languageOf({ country: 'FR', area: '69' }), 'fr');
    assert.equal(languageOf({ country: 'BE', area: 'Liège' }), 'fr');
    assert.equal(languageOf({ country: 'BE', area: 'Antwerpen' }), 'nl');
    assert.equal(languageOf({ country: 'BE', area: 'East Flanders' }), 'nl');
    assert.equal(languageOf({ country: 'CH', area: 'Zürich' }), 'de');
    assert.equal(languageOf({ country: 'CH', area: 'Vaud' }), 'fr');
    assert.equal(languageOf({ country: 'GB', area: 'England' }), 'en');
});

test('an application names the event and its dates, and asks only for what is not published', () => {
    const asking = application(EVENT, FACTS, 'fr');
    const priced = application({ ...EVENT, price_status: 'published', stand_price: 90, application_closes: '2027-02-01' }, FACTS, 'fr');

    assert.match(asking.subject, /Marché des Lucioles/);
    assert.match(asking.body, /1–2 mai 2027/);
    assert.match(asking.body, /tarif/);
    assert.match(asking.body, /date limite/);
    assert.doesNotMatch(priced.body, /tarif|date limite/);
    assert.deepEqual(asking.missing, []);
});

test('an event whose next date is not announced is asked for its date, never given last year’s', () => {
    const { subject, body } = application({ ...EVENT, start: '2026-05-01', end: '2026-05-02', date_status: 'last_edition' }, FACTS, 'fr');

    assert.doesNotMatch(subject + body, /2026/);
    assert.match(body, /dates de la prochaine édition/);
});

test('facts not given yet are marked in the text and listed', () => {
    const { body, missing } = application(EVENT, {}, 'fr');

    assert.match(body, /\[SIRET\]/);
    assert.deepEqual(missing, ['person', 'siret', 'insurance', 'email', 'phone']);
});

test('no message ever names a licensed character', () => {
    for (const language of ['fr', 'en', 'nl', 'de', 'es', 'it']) {
        const texts = application(EVENT, FACTS, language).body + shopMessage({ name: 'X', pick: ['sticker'] }, FACTS, language, 'https://example.test').body;
        assert.doesNotMatch(texts, /[ée]voli|eevee|pok[ée]mon|undefined|null/i);
    }
});

test('a shop message proposes what suits the shop and carries its own order link', () => {
    const { body } = shopMessage({ name: 'La Loutre', pick: ['sticker', 'print'], buys: 'deposit' }, FACTS, 'fr', 'https://example.test/#k-abc');

    assert.match(body, /stickers et tirages/);
    assert.match(body, /https:\/\/example\.test\/#k-abc/);
    assert.match(body, /dépôt-vente/);
});

test('an order link holds the shop, its language and its selection, and nothing else', () => {
    const link = orderLink('https://example.test/trade', { name: 'L’Étoile & Cie', pick: ['sticker'], contact: 'secret@example.test' }, 'fr');

    assert.match(link, /#k-[\w-]+$/);
    assert.deepEqual(readOrderLink(new URL(link).hash), { shop: 'L’Étoile & Cie', pick: ['sticker'], language: 'fr' });
    assert.equal(readOrderLink('#k-%%%'), null);
    assert.equal(readOrderLink(''), null);
});

test('an event with no known town leaves a visible gap in its application', () => {
    assert.match(application({ ...EVENT, city: null }, FACTS, 'fr').body, /à \[ville\]/);
    assert.match(application({ ...EVENT, city: null }, FACTS, 'en').body, /in \[town\]/);
});
