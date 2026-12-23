import { describe, expect, it, vi } from 'vitest';

vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));
vi.mock('./useRulePrice.ts', () => ({ describeAction: (action: { kind: string; value: number }) => `${action.kind} ${action.value}` }));

const { describeRule, pickTargets, precisionOf, targetColor, targetKey, targetLabel } = await import('./discountTargets.ts');

const target = (kind: 'category' | 'format' | 'product', id: string, extra = {}) => ({ kind, id, variant: '', collectionId: '', ...extra });
const categories = [
    { id: 't1', name: 'Print', color: '#123456', archived: false, variants: ['A3', 'A4'], archivedVariants: ['A4'] },
    { id: 't2', name: 'Sticker', color: '#abcdef', archived: false, variants: [], archivedVariants: [], formats: [{ id: 'f1', name: 'mat' }] },
];
const products = [
    { id: 'p1', displayName: 'Print Renard', categoryId: 't1', collectionId: 'c1', collectionName: 'Eevee', activeVariants: ['S', 'M'] },
    { id: 'p2', displayName: 'Sticker Mousse', categoryId: 't2', collectionId: null, collectionName: null, activeVariants: [] },
] as never[];

describe('targetKey', () => {
    it('joins kind and id', () => {
        expect(targetKey(target('category', 'abc'))).toBe('category:abc');
    });
});

describe('pickTargets', () => {
    const narrowed = target('category', 't1', { variant: 'A3', collectionId: 'c1' });

    it('keeps the remaining targets in order with their precision and appends new picks', () => {
        const kept = target('product', 'p2');
        const picked = pickTargets([narrowed, kept], ['product:p2', 'category:t1', 'product:p1']);
        expect(picked[0]).toBe(narrowed);
        expect(picked[1]).toBe(kept);
        expect(picked[2]).toEqual(target('product', 'p1'));
    });

    it('drops every target of a de-selected kind and id', () => {
        const twice = [narrowed, target('category', 't1', { variant: 'A4' }), target('product', 'p2')];
        expect(pickTargets(twice, ['product:p2'])).toEqual([target('product', 'p2')]);
    });

    it('does not duplicate a kept key', () => {
        expect(pickTargets([narrowed], ['category:t1'])).toEqual([narrowed]);
    });
});

describe('targetLabel', () => {
    it('writes name, collection and variant', () => {
        expect(targetLabel(target('category', 't1', { collectionId: 'c1', variant: 'A3' }), categories, products)).toBe('Print · Eevee · A3');
        expect(targetLabel(target('product', 'p1', { variant: 'M' }), categories, products)).toBe('Print Renard · M');
    });

    it('falls back to the name the API returned', () => {
        expect(targetLabel(target('product', 'gone', { name: 'Ancien', collectionId: 'c9', collectionName: 'Vieille' }), categories, products)).toBe('Ancien · Vieille');
    });
});

describe('a format target', () => {
    const made = [{ id: 'p3', displayName: 'Sticker Lune', categoryId: 't2', formatId: 'f1', collectionId: 'c2', collectionName: 'Lune', activeVariants: [] }] as never[];

    it('is named after its category and colored like it', () => {
        expect(targetLabel(target('format', 'f1'), categories, made)).toBe('Sticker · mat');
        expect(targetColor(target('format', 'f1'), categories, made)).toBe('#abcdef');
    });

    it('can be narrowed to the collections of its products, to no variant', () => {
        expect(precisionOf(target('format', 'f1'), categories, made)).toEqual({ collections: [['c2', 'Lune']], variants: [] });
    });
});

describe('targetColor', () => {
    it('is the category colour, also for a product', () => {
        expect(targetColor(target('category', 't2'), categories, products)).toBe('#abcdef');
        expect(targetColor(target('product', 'p1'), categories, products)).toBe('#123456');
        expect(targetColor(target('product', 'gone'), categories, products)).toBeNull();
    });
});

describe('precisionOf', () => {
    it('offers the collections and active variants of a category', () => {
        expect(precisionOf(target('category', 't1'), categories, products)).toEqual({ collections: [['c1', 'Eevee']], variants: ['A3'] });
        expect(precisionOf(target('category', 't2'), categories, products)).toEqual({ collections: [], variants: [] });
    });

    it('keeps a chosen archived variant and offers a product its variants', () => {
        expect(precisionOf(target('category', 't1', { variant: 'A4' }), categories, products).variants).toEqual(['A3', 'A4']);
        expect(precisionOf(target('product', 'p1', { variant: 'XL' }), categories, products)).toEqual({ collections: [], variants: ['S', 'M', 'XL'] });
    });
});

describe('describeRule', () => {
    const action = { kind: 'fixedPrice', value: 1500 };

    it('joins conditions with and, targets with or', () => {
        const conditions = [
            { quantity: 2, targets: [target('category', 't1'), target('product', 'p1')] },
            { quantity: 1, targets: [target('category', 't2')] },
        ];
        expect(describeRule({ manual: false, conditions, action }, categories, products)).toBe('2 Print discounts.list.or Print Renard discounts.form.and 1 Sticker → fixedPrice 1500');
    });

    it('is empty while a condition has no target or no quantity, or the action no value', () => {
        expect(describeRule({ manual: false, conditions: [{ quantity: 1, targets: [] }], action }, categories, products)).toBeNull();
        expect(describeRule({ manual: false, conditions: [{ quantity: 0, targets: [target('category', 't1')] }], action }, categories, products)).toBeNull();
        expect(describeRule({ manual: true, conditions: [], action: { kind: 'percentOff', value: 0 } }, categories, products)).toBeNull();
    });

    it('covers the whole order for a manual rule', () => {
        expect(describeRule({ manual: true, conditions: [], action: { kind: 'amountOff', value: 200 } }, categories, products)).toMatch(/^discounts\.form\.wholeOrder → /);
    });
});
