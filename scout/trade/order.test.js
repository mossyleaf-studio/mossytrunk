import assert from 'node:assert/strict';
import { test } from 'node:test';
import { PRODUCTS, TERMS } from './catalogue.js';
import { orderText, shown, starter, tally, tradePrice } from './order.js';

const terms = { share: .5, starter: { sticker: 5, print: 4 } };
const products = [
    { id: 'a', kind: 'sticker', retail: 300, name: { en: 'Fox' }, first: true },
    { id: 'b', kind: 'print', retail: 500, name: { en: 'Tanuki' }, first: true },
    { id: 'c', kind: 'sticker', retail: 300, name: { en: 'Deer' }, first: true, soldOut: true },
    { id: 'd', kind: 'sticker', retail: 300, name: { en: 'Marten' } },
];

test('a shop pays its share of the retail price, to the cent', () => {
    assert.equal(tradePrice({ retail: 300 }, terms), 150);
    assert.equal(tradePrice({ retail: 495 }, terms), 248);
});

test('the total counts whole positive quantities of what can be ordered', () => {
    assert.deepEqual(tally({ a: 10, b: 3 }, products, terms), { pieces: 13, total: 2250 });
    assert.deepEqual(tally({ a: -2, b: 'x', c: 4 }, products, terms), { pieces: 0, total: 0 });
});

test('a starter order holds the first designs of the kinds chosen for the shop and nothing sold out', () => {
    assert.deepEqual(starter(['sticker'], products, terms), { a: 5 });
    assert.deepEqual(starter([], products, terms), { a: 5, b: 4 });
});

test('the kinds chosen for the shop come first', () => {
    assert.deepEqual(shown(['print'], products).map((group) => group.map(({ id }) => id)), [['b'], ['a', 'c', 'd']]);
    assert.deepEqual(shown([], products).map((group) => group.map(({ id }) => id)), [['a', 'b', 'c', 'd']]);
    assert.deepEqual(shown(['keychain'], products).map((group) => group.length), [4]);
});

test('the order text lists each line and ends on the total when nothing else is filled in', () => {
    const text = orderText({ a: 5 }, { shop: 'La Clairière', person: 'Ana', address: '', note: '' }, products, terms, 'en');
    assert.match(text, /La Clairière/);
    assert.match(text, /5 × Fox, sticker \[a\] – €1\.50 each – €7\.50/);
    assert.match(text, /Total: €7\.50$/);
    assert.doesNotMatch(text, /Address/);
});

test('the real range has unique ids, a name in every language and no licensed character', () => {
    assert.equal(new Set(PRODUCTS.map(({ id }) => id)).size, PRODUCTS.length);
    for (const { id, kind, retail, name } of PRODUCTS) {
        assert.ok(TERMS.starter[kind], id);
        assert.ok(Number.isInteger(retail) && retail > 0, id);
        assert.deepEqual(Object.keys(name), ['fr', 'en', 'nl', 'de'], id);
        assert.doesNotMatch([id, ...Object.values(name)].join(' '), /[ée]voli|eevee|aquali|givrali|mentali|noctali|nymphali|phyllali|pyroli|voltali|pok[ée]mon|calcifer|ghibli|toothless|krokmou|derpy|suss/i, id);
    }
});

test('shops pay the full website price', () => {
    assert.ok(PRODUCTS.every((product) => tradePrice(product, TERMS) === product.retail));
});

test('the starter order of a shop that takes everything stays a small first order', () => {
    const { total } = tally(starter([], PRODUCTS, TERMS), PRODUCTS, TERMS);
    assert.ok(total > 0 && total <= 20000, String(total));
});
