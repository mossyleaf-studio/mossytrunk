import { describe, expect, it, vi } from 'vitest';
import cases from '../../../tests/Fixtures/cost-allocation.json';

vi.mock('./useApi.js', () => ({ useApi: () => ({}) }));

const { landedCosts } = await import('./usePurchasing.js');

describe('landedCosts', () => {
    it.each([...cases.landedCosts, ...cases.landedCostsDraft])('lands $prices with discount $discount and fees $deliveryFees', ({ prices, discount, deliveryFees, expected }) => {
        const lines = prices.map((totalPrice) => ({ totalPrice }));
        expect(landedCosts(lines, discount, deliveryFees)).toEqual(expected);
    });
});
