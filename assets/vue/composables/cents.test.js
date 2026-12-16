import { describe, expect, it } from 'vitest';
import allocation from '../../../tests/Fixtures/cost-allocation.json';
import rounding from '../../../tests/Fixtures/money-rounding.json';
import { equally, fromCents, proportionally, prorate, roundHalfAwayFromZero, toBasisPoints, toCents } from './cents.js';

describe('roundHalfAwayFromZero', () => {
    it.each([[0.5, 1], [-0.5, -1], [2.5, 3], [-2.5, -3], [1.4, 1], [-1.4, -1], [-0.2, 0]])('rounds %f to %i', (value, expected) => {
        expect(roundHalfAwayFromZero(value)).toBe(expected);
    });
});

describe('prorate', () => {
    it.each(rounding.prorate)('prorates $cents by $part/$whole', ({ cents, part, whole, expected }) => {
        expect(prorate(cents, part, whole)).toBe(expected);
    });
});

describe('toCents', () => {
    it.each(rounding.eurosToCents)('converts $euros euros', ({ euros, expected }) => {
        expect(toCents(euros)).toBe(expected);
    });

    it('converts a percent to basis points', () => {
        expect(toBasisPoints(12.8)).toBe(1280);
    });
});

describe('fromCents', () => {
    it('converts cents to euros', () => {
        expect(fromCents(1250)).toBe(12.5);
    });
});

describe('equally', () => {
    it.each(allocation.equally)('shares $amount over $parts parts', ({ amount, parts, expected }) => {
        expect(equally(amount, parts)).toEqual(expected);
    });
});

describe('proportionally', () => {
    it.each(allocation.proportionally)('shares $amount over weights $weights', ({ amount, weights, expected }) => {
        expect(proportionally(amount, weights)).toEqual(expected);
    });
});
