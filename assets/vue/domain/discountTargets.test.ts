import { describe, expect, it } from 'vitest';
import { pickTargets, precisionOf, targetKey } from './discountTargets.ts';

const target = (kind: 'category' | 'product', id: string, extra = {}) => ({ kind, id, variant: '', collectionId: '', ...extra });
const categories = [
    { id: 't1', name: 'Print', color: '#123456', archived: false, variants: ['A3', 'A4'], archivedVariants: ['A4'] },
    { id: 't2', name: 'Sticker', color: '#abcdef', archived: false, variants: [], archivedVariants: [] },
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
