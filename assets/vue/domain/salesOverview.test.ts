import { describe, expect, it } from 'vitest';
import { ratio, salesChanges } from './salesOverview.ts';

const sold = { orders: 4, gross: 4200, revenue: 3700, discount: 500, margin: 2500 };

describe('sales overview', () => {
    it('compares nothing without a previous period', () => {
        expect(salesChanges(sold, null)).toBeNull();
    });

    it('gives amounts in cents and rates in points', () => {
        expect(salesChanges(sold, { orders: 1, gross: 600, revenue: 600, discount: 0, margin: 300 })).toEqual({
            margin: 2200,
            marginRate: 17.6,
            revenue: 3100,
            basket: 325,
            discountShare: 11.9,
        });
    });

    it('divides by no zero', () => {
        expect(ratio(5, 0)).toBeNull();
        expect(salesChanges(sold, { orders: 1, gross: 0, revenue: 0, discount: 0, margin: -200 })).toMatchObject({ marginRate: null, discountShare: null });
    });
});
