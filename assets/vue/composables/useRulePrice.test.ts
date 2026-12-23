import { describe, expect, it, vi } from 'vitest';
import fixture from '../../../tests/Fixtures/rule-price.json';

vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

const { pricingDay, priceAt, regularPrice, savingOn } = await import('./useRulePrice.ts');

describe('pricingDay', () => {
    it('is null while the rule is running', () => {
        expect(pricingDay('2026-01-01', '2026-12-31', '2026-06-01')).toBeNull();
        expect(pricingDay(null, null, '2026-06-01')).toBeNull();
    });

    it('is the end day once the rule ended', () => {
        expect(pricingDay('2026-01-01', '2026-03-01', '2026-06-01')).toBe('2026-03-01');
    });

    it('is the start day before the rule starts', () => {
        expect(pricingDay('2026-09-01', null, '2026-06-01')).toBe('2026-09-01');
    });
});

const product = (overrides: Record<string, unknown> = {}) => ({ id: 'p', categoryId: 't', collectionId: null, formatId: null as string | null, sellingPrice: 1000, variants: [] as string[], priceHistory: [], ...overrides });

describe('priceAt', () => {
    const history = [{ sinceDay: '2026-01-01', price: 800 }, { sinceDay: '2026-03-01', price: 1000 }];

    it('uses the selling price without a day or a history', () => {
        expect(priceAt(product({ sellingPrice: 1200, priceHistory: history }), null)).toBe(1200);
        expect(priceAt(product({ sellingPrice: 1200 }), '2026-02-01')).toBe(1200);
    });

    it('follows the price in force on the day', () => {
        expect(priceAt(product({ priceHistory: history }), '2026-02-01')).toBe(800);
        expect(priceAt(product({ priceHistory: history }), '2026-03-01')).toBe(1000);
        expect(priceAt(product({ priceHistory: history }), '2025-01-01')).toBe(800);
    });
});

describe('regularPrice', () => {
    const products = [product({ id: 'a', sellingPrice: 500 }), product({ id: 'b', sellingPrice: 900 }), product({ id: 'c', categoryId: 'other', sellingPrice: 100 })];
    const byCategory = (quantity: number) => ({ quantity, targets: [{ kind: 'category', id: 't' }] });

    it('sums the cheapest and the dearest match of each condition by quantity', () => {
        expect(regularPrice(products, [byCategory(2)])).toEqual({ min: 1000, max: 1800 });
        expect(regularPrice(products, [byCategory(1), { quantity: 3, targets: [{ kind: 'product', id: 'c' }] }])).toEqual({ min: 800, max: 1200 });
    });

    it('is null without conditions, targets, matches or quantity', () => {
        expect(regularPrice(products, [])).toBeNull();
        expect(regularPrice(products, [{ quantity: 1, targets: [{ kind: 'category', id: '' }] }])).toBeNull();
        expect(regularPrice(products, [{ quantity: 1, targets: [{ kind: 'category', id: 'missing' }] }])).toBeNull();
        expect(regularPrice(products, [byCategory(0)])).toBeNull();
    });

    it('matches a format target by the format of the product', () => {
        const made = [product({ id: 'a', sellingPrice: 500, formatId: 'f' }), product({ id: 'b', sellingPrice: 900, formatId: 'other' })];

        expect(regularPrice(made, [{ quantity: 1, targets: [{ kind: 'format', id: 'f' }] }])).toEqual({ min: 500, max: 500 });
    });

    it('only matches products offering the variant', () => {
        const withVariant = [product({ id: 'v', sellingPrice: 700, variants: ['Rouge'] })];
        const condition = (variant: string) => ({ quantity: 1, targets: [{ kind: 'product', id: 'v', variant }] });
        expect(regularPrice(withVariant, [condition(' rouge ')])).toEqual({ min: 700, max: 700 });
        expect(regularPrice(withVariant, [condition('Bleu')])).toBeNull();
    });
});

describe('savingOn', () => {
    it('is nothing without a value', () => {
        expect(savingOn(1000, { kind: 'percentOff', value: 0 })).toBe(0);
    });

    it('is the gap to a fixed price, never negative', () => {
        expect(savingOn(3400, { kind: 'fixedPrice', value: 1500 })).toBe(1900);
        expect(savingOn(1000, { kind: 'fixedPrice', value: 1500 })).toBe(0);
    });

    it('caps an amount off at the regular price', () => {
        expect(savingOn(3400, { kind: 'amountOff', value: 500 })).toBe(500);
        expect(savingOn(300, { kind: 'amountOff', value: 500 })).toBe(300);
    });

    it('rounds a percentage to the cent like the PHP DiscountAction', () => {
        expect(savingOn(3400, { kind: 'percentOff', value: 1000 })).toBe(340);
        expect(savingOn(100, { kind: 'percentOff', value: 3333 })).toBe(33);
    });
});

describe('savingOn shared fixture', () => {
    it.each(fixture.saving)('saves $expected with $kind $value on $regular', ({ kind, value, regular, expected }) => {
        expect(savingOn(regular, { kind, value })).toBe(expected);
    });
});
