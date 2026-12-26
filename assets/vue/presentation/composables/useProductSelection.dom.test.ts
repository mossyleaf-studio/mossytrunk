import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';
import { toCents } from '../../domain/cents.ts';
import type { Product } from '../../domain/product.ts';
import { useProductFilters } from './useProductFilters.ts';
import { useProductSelection } from './useProductSelection.ts';

vi.mock('../../i18n/index.ts', () => ({ t: (key: string, count?: number) => (count === undefined ? key : `${key}:${count}`) }));

const product = (id: string, categoryId: string) => ({
    id,
    categoryId,
    collectionId: null,
    collectionName: null,
    kind: 'article',
    archived: false,
    variants: [],
    buyingPrice: toCents(1),
    lowStock: false,
    displayName: `Produit ${id}`,
    reference: `REF-${id}`,
});

const categories = ref([
    { id: 't1', name: 'Carte', variants: [] },
    { id: 't2', name: 'Sticker', variants: [] },
]);
const build = () => useProductFilters(ref([product('a', 't1'), product('b', 't1'), product('c', 't2'), product('d', 't2')]), categories, categories, ref(new Map()));
const listed = (filters: ReturnType<typeof build>) => filters.filtered.value.map((item) => item.id);

describe('useProductFilters selection across filters', () => {
    beforeEach(() => window.history.replaceState(null, '', '/products'));

    it('keeps the ticked products when the search changes, and counts the hidden ones', () => {
        const filters = build();
        filters.search.value = 'REF-a';
        filters.selectedIds.value = ['a'];
        filters.search.value = 'REF-c';
        filters.selectedIds.value = [...filters.selectedIds.value, 'c'];

        expect(listed(filters)).toEqual(['c']);
        expect(filters.selectedIds.value).toEqual(['a', 'c']);
        expect(filters.hiddenSelectedCount.value).toBe(1);
    });

    it('ticks every listed product and leaves the hidden ticked ones', () => {
        const filters = build();
        filters.selectedIds.value = ['a'];
        filters.categoryIds.value = ['t2'];
        filters.toggleAllVisible();

        expect(filters.selectedIds.value).toEqual(['a', 'c', 'd']);
        expect(filters.hiddenSelectedCount.value).toBe(1);
    });

    it('unticks the listed products only', () => {
        const filters = build();
        filters.selectedIds.value = ['a', 'c', 'd'];
        filters.categoryIds.value = ['t2'];
        filters.toggleAllVisible();

        expect(filters.selectedIds.value).toEqual(['a']);
        expect(filters.hiddenSelectedCount.value).toBe(1);
    });

    it('still clears the selection when the kind changes', async () => {
        const filters = build();
        filters.selectedIds.value = ['a'];
        filters.kind.value = 'supply';
        await nextTick();

        expect(filters.selectedIds.value).toEqual([]);
    });
});

describe('useProductSelection', () => {
    const products = ref([product('a', 't1'), product('b', 't1'), product('c', 't2')] as unknown as Product[]);
    const selection = (ids: string[], hidden: number) => {
        const selectedIds = ref(ids);
        return { selectedIds, ...useProductSelection(products, selectedIds, ref(hidden)) };
    };

    it('finds the ticked products among all of them, hidden ones included', () => {
        expect(selection(['c', 'a'], 1).selected.value.map((item) => item.id)).toEqual(['a', 'c']);
    });

    it('counts the hidden products apart, and warns before deleting them', () => {
        const { summary, deleteMessage } = selection(['a', 'c'], 1);
        expect(summary.value).toBe('products.selection.count:2, products.selection.hidden:1');
        expect(deleteMessage.value).toBe('products.selection.hiddenWarning:1 products.selection.deleteMessage');
    });

    it('says nothing of hidden products when there is none', () => {
        const { summary, deleteMessage } = selection(['a'], 0);
        expect(summary.value).toBe('products.selection.count:1');
        expect(deleteMessage.value).toBe('products.selection.deleteMessage');
    });

    it('unticks one product only', () => {
        const { selectedIds, untick } = selection(['a', 'c'], 0);
        untick('a');
        expect(selectedIds.value).toEqual(['c']);
    });
});
