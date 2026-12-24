import { describe, expect, it } from 'vitest';
import cases from '../../../tests/Fixtures/cost-allocation.json';
import { landedCosts, lineLabel } from './supplierOrderLines.ts';

describe('landedCosts', () => {
    it.each([...cases.landedCosts, ...cases.landedCostsDraft])('lands $prices with discount $discount and fees $deliveryFees', ({ prices, discount, deliveryFees, expected }) => {
        const lines = prices.map((totalPrice) => ({ totalPrice }));
        expect(landedCosts(lines, discount, deliveryFees)).toEqual(expected);
    });
});

describe('lineLabel', () => {
    it('adds the variant after the name', () => {
        expect(lineLabel({ displayName: 'Aurore' }, 'A5')).toBe('Aurore — A5');
        expect(lineLabel({ displayName: 'Aurore' }, null)).toBe('Aurore');
    });
});
