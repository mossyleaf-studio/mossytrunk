import { describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import { fromCents, toCents } from '../domain/cents.ts';

const cents = (value: number) => toCents(fromCents(value));

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({}) }));

const { BY_PAID, useSupplierOrderPricing } = await import('./useSupplierOrderPricing.ts');

const formWith = (overrides = {}) => reactive({
    lines: [{ quantity: 2, totalPrice: cents(1000), group: null }, { quantity: 1, totalPrice: cents(3000), group: null }],
    discount: 0,
    deliveryFees: 0,
    currency: 'EUR',
    exchangeRate: 1,
    ...overrides,
});

describe('useSupplierOrderPricing', () => {
    it('sums lines, fees and discount into the total', () => {
        const pricing = useSupplierOrderPricing(formWith({ discount: 400, deliveryFees: 200 }));
        expect(pricing.subtotal.value).toBe(4000);
        expect(pricing.discount.value).toBe(400);
        expect(pricing.total.value).toBe(3800);
    });

    it('deduces the discount from the amount paid', () => {
        const pricing = useSupplierOrderPricing(formWith({ deliveryFees: 200 }));
        pricing.adjustBy.value = BY_PAID;
        pricing.paid.value = toCents(37);
        expect(pricing.discount.value).toBe(500);
        expect(pricing.total.value).toBe(3700);
        expect(pricing.paidTooHigh.value).toBe(false);
    });

    it('flags a paid amount above the order and never goes negative', () => {
        const pricing = useSupplierOrderPricing(formWith());
        pricing.adjustBy.value = BY_PAID;
        pricing.paid.value = toCents(50);
        expect(pricing.paidTooHigh.value).toBe(true);
        expect(pricing.discount.value).toBe(0);
    });

    it('spreads discount and fees into unit costs, converted from dollars', () => {
        const pricing = useSupplierOrderPricing(formWith({ discount: 400, deliveryFees: 200, currency: 'USD', exchangeRate: 0.5 }));
        expect(pricing.dollars.value).toBe(true);
        expect(pricing.unitCosts.value).toEqual([250, 1400]);
        expect(pricing.inEuros(1000)).toBe(500);
    });

    it('gives a zero unit cost to a line without quantity', () => {
        const pricing = useSupplierOrderPricing(formWith({ lines: [{ quantity: 0, totalPrice: cents(1000), group: null }] }));
        expect(pricing.unitCosts.value).toEqual([0]);
    });

    it('prices open lines of a group from its price and counts them in the subtotal and unit costs', () => {
        const pricing = useSupplierOrderPricing(formWith({
            groups: [{ id: 'g', price: cents(3000) }],
            lines: [{ quantity: 10, totalPrice: null, group: 'g' }, { quantity: 5, totalPrice: cents(1000), group: 'g' }],
        }));
        expect(pricing.prices.value).toEqual([2000, 1000]);
        expect(pricing.subtotal.value).toBe(3000);
        expect(pricing.unitCosts.value).toEqual([200, 200]);
    });
});
