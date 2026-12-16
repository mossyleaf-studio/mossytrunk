import { describe, expect, it, vi } from 'vitest';
import cases from '../../../tests/Fixtures/cost-allocation.json';

vi.mock('./useApi.js', () => ({ useApi: () => ({}) }));

const { equally, landedCosts, proportionally } = await import('./usePurchasing.js');

describe('equally', () => {
    it.each(cases.equally)('shares $amount over $parts parts', ({ amount, parts, expected }) => {
        expect(equally(amount, parts)).toEqual(expected);
    });
});

describe('proportionally', () => {
    it.each(cases.proportionally)('shares $amount over weights $weights', ({ amount, weights, expected }) => {
        expect(proportionally(amount, weights)).toEqual(expected);
    });
});

describe('landedCosts', () => {
    it.each([...cases.landedCosts, ...cases.landedCostsDraft])('lands $prices with discount $discount and fees $deliveryFees', ({ prices, discount, deliveryFees, expected }) => {
        const lines = prices.map((totalPrice) => ({ totalPrice }));
        expect(landedCosts(lines, discount, deliveryFees)).toEqual(expected);
    });
});
