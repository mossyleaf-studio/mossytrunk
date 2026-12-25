import { describe, expect, it } from 'vitest';
import { hasUnknownCosts, sumChecked, sumOrders } from './orderTotals.ts';

const orders = [
    { id: 'a', total: 1000, profit: 400, refundedAt: null },
    { id: 'b', total: 500, profit: 150, refundedAt: null },
    { id: 'c', total: 900, profit: 300, refundedAt: '2026-12-01T10:00:00+00:00' },
];

describe('sumOrders', () => {
    it('leaves refunded and cancelled orders out', () => {
        expect(sumOrders(orders)).toEqual({ total: 1500, profit: 550 });
    });

    it('is zero without orders', () => {
        expect(sumOrders([])).toEqual({ total: 0, profit: 0 });
    });
});

describe('sumChecked', () => {
    it('sums only the ticked orders', () => {
        expect(sumChecked(orders, ['b', 'c'])).toEqual({ total: 500, profit: 150 });
    });
});

describe('hasUnknownCosts', () => {
    it('is true as soon as one order has a line of unknown cost', () => {
        expect(hasUnknownCosts([{ unknownCosts: 0 }, { unknownCosts: 2 }])).toBe(true);
        expect(hasUnknownCosts([{ unknownCosts: 0 }])).toBe(false);
    });
});
