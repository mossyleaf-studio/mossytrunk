import assert from 'node:assert/strict';
import { test } from 'node:test';
import { inList, press } from './marks.js';

const listsOf = (mark) => ['all', 'favorite', 'hidden'].filter((list) => inList(mark, list));

test('a hidden record leaves the main list and stays in its own', () => {
    assert.deepEqual(listsOf(null), ['all']);
    assert.deepEqual(listsOf('favorite'), ['all', 'favorite']);
    assert.deepEqual(listsOf('hidden'), ['hidden']);
});

test('pressing a mark sets it, pressing it again takes it off', () => {
    assert.equal(press(null, 'favorite'), 'favorite');
    assert.equal(press('favorite', 'favorite'), null);
    assert.equal(press('favorite', 'hidden'), 'hidden');
    assert.equal(press('hidden', 'hidden'), null);
});
