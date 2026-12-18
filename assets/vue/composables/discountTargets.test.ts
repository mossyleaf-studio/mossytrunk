import { describe, expect, it, vi } from 'vitest';

vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));
vi.mock('./useRulePrice.js', () => ({ describeAction: (action: { kind: string; value: number }) => `${action.kind} ${action.value}` }));

const { describeRule, pickTargets, precisionOf, targetColor, targetKey, targetLabel } = await import('./discountTargets.ts');

const target = (kind: 'type' | 'product', id: string, extra = {}) => ({ kind, id, variant: '', collectionId: '', ...extra });
const types = [
    { id: 't1', name: 'Print', color: '#123456', archived: false, variants: ['A3', 'A4'], archivedVariants: ['A4'] },
    { id: 't2', name: 'Sticker', color: '#abcdef', archived: false, variants: [], archivedVariants: [] },
];
const products = [
    { id: 'p1', displayName: 'Print Renard', typeId: 't1', collectionId: 'c1', collectionName: 'Eevee', activeVariants: ['S', 'M'] },
    { id: 'p2', displayName: 'Sticker Mousse', typeId: 't2', collectionId: null, collectionName: null, activeVariants: [] },
] as never[];

describe('targetKey', () => {
    it('joins kind and id', () => {
        expect(targetKey(target('type', 'abc'))).toBe('type:abc');
    });
});

describe('pickTargets', () => {
    const narrowed = target('type', 't1', { variant: 'A3', collectionId: 'c1' });

    it('keeps the remaining targets in order with their precision and appends new picks', () => {
        const kept = target('product', 'p2');
        const picked = pickTargets([narrowed, kept], ['product:p2', 'type:t1', 'product:p1']);
        expect(picked[0]).toBe(narrowed);
        expect(picked[1]).toBe(kept);
        expect(picked[2]).toEqual(target('product', 'p1'));
    });

    it('drops every target of a de-selected kind and id', () => {
        const twice = [narrowed, target('type', 't1', { variant: 'A4' }), target('product', 'p2')];
        expect(pickTargets(twice, ['product:p2'])).toEqual([target('product', 'p2')]);
    });

    it('does not duplicate a kept key', () => {
        expect(pickTargets([narrowed], ['type:t1'])).toEqual([narrowed]);
    });
});

describe('targetLabel', () => {
    it('writes name, collection and variant', () => {
        expect(targetLabel(target('type', 't1', { collectionId: 'c1', variant: 'A3' }), types, products)).toBe('Print · Eevee · A3');
        expect(targetLabel(target('product', 'p1', { variant: 'M' }), types, products)).toBe('Print Renard · M');
    });

    it('falls back to the name the API returned', () => {
        expect(targetLabel(target('product', 'gone', { name: 'Ancien', collectionId: 'c9', collectionName: 'Vieille' }), types, products)).toBe('Ancien · Vieille');
    });
});

describe('targetColor', () => {
    it('is the type colour, also for a product', () => {
        expect(targetColor(target('type', 't2'), types, products)).toBe('#abcdef');
        expect(targetColor(target('product', 'p1'), types, products)).toBe('#123456');
        expect(targetColor(target('product', 'gone'), types, products)).toBeNull();
    });
});

describe('precisionOf', () => {
    it('offers the collections and active variants of a type', () => {
        expect(precisionOf(target('type', 't1'), types, products)).toEqual({ collections: [['c1', 'Eevee']], variants: ['A3'] });
        expect(precisionOf(target('type', 't2'), types, products)).toEqual({ collections: [], variants: [] });
    });

    it('keeps a chosen archived variant and offers a product its variants', () => {
        expect(precisionOf(target('type', 't1', { variant: 'A4' }), types, products).variants).toEqual(['A3', 'A4']);
        expect(precisionOf(target('product', 'p1', { variant: 'XL' }), types, products)).toEqual({ collections: [], variants: ['S', 'M', 'XL'] });
    });
});

describe('describeRule', () => {
    const action = { kind: 'fixedPrice', value: 1500 };

    it('joins conditions with and, targets with or', () => {
        const conditions = [
            { quantity: 2, targets: [target('type', 't1'), target('product', 'p1')] },
            { quantity: 1, targets: [target('type', 't2')] },
        ];
        expect(describeRule({ manual: false, conditions, action }, types, products)).toBe('2 Print discounts.list.or Print Renard discounts.form.and 1 Sticker → fixedPrice 1500');
    });

    it('is empty while a condition has no target or no quantity, or the action no value', () => {
        expect(describeRule({ manual: false, conditions: [{ quantity: 1, targets: [] }], action }, types, products)).toBeNull();
        expect(describeRule({ manual: false, conditions: [{ quantity: 0, targets: [target('type', 't1')] }], action }, types, products)).toBeNull();
        expect(describeRule({ manual: true, conditions: [], action: { kind: 'percentOff', value: 0 } }, types, products)).toBeNull();
    });

    it('covers the whole order for a manual rule', () => {
        expect(describeRule({ manual: true, conditions: [], action: { kind: 'amountOff', value: 200 } }, types, products)).toMatch(/^discounts\.form\.wholeOrder → /);
    });
});
