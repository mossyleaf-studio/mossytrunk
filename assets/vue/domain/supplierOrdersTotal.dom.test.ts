import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import { listedTotal } from './supplierOrdersTotal.ts';

const order = (total: number, currency: 'EUR' | 'USD' = 'EUR') => ({ total: total as Cents, currency });

describe('listedTotal', () => {
    it('adds the totals of orders in the same currency', () => {
        expect(listedTotal([order(25_200), order(28_240)])).toEqual({ total: 53_440, currency: 'EUR' });
        expect(listedTotal([order(10_000, 'USD'), order(5_000, 'USD')])).toEqual({ total: 15_000, currency: 'USD' });
    });

    it('says nothing for no order or for mixed currencies', () => {
        expect(listedTotal([])).toBeUndefined();
        expect(listedTotal([order(100), order(100, 'USD')])).toBeUndefined();
    });
});
