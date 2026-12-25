import { describe, expect, it } from 'vitest';
import { returnedUnitsOf, unitsOf } from './orderUnits.ts';

describe('units of an order', () => {
    const lines = [{ productId: 'print', quantity: 2 }, { productId: null, quantity: 3 }];

    it('counts every unit, and returns to stock only those of a product', () => {
        expect(unitsOf(lines)).toBe(5);
        expect(returnedUnitsOf(lines)).toBe(2);
    });

    it('is zero without a line', () => {
        expect(unitsOf([])).toBe(0);
        expect(returnedUnitsOf([])).toBe(0);
    });
});
