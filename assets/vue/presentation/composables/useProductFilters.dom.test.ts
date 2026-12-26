import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';
import { toCents } from '../../domain/cents.ts';
import { NO_COLLECTION, useProductFilters } from './useProductFilters.ts';

type Filters = ReturnType<typeof useProductFilters>;
type Item = ReturnType<typeof product>;

vi.mock('../../i18n/index.ts', () => ({ t: (key: string) => key }));

const product = (id: string, categoryId: string, collectionId: string | null) => ({
    id,
    categoryId,
    collectionId,
    collectionName: collectionId ? `Collection ${collectionId}` : null,
    kind: 'article',
    archived: false,
    variants: [],
    buyingPrice: toCents(1),
    lowStock: false,
    displayName: `Produit ${id}`,
    reference: `REF-${id}`,
});

const catalogue = [
    product('a', 't1', 'c1'),
    product('b', 't1', 'c2'),
    product('c', 't2', 'c1'),
    product('d', 't2', null),
];
const categories = ref([
    { id: 't1', name: 'Carte', variants: [] },
    { id: 't2', name: 'Sticker', variants: [] },
]);

const open = (search = '') => window.history.replaceState(null, '', `/products${search}`);
const build = (products: Item[] = catalogue) => useProductFilters(ref(products), categories, categories, ref(new Map()));
const ids = (filters: Filters) => filters.filtered.value.map((item) => item.id);

describe('useProductFilters collection filter', () => {
    beforeEach(() => open());

    it('lists the collections of the products shown, with « Sans collection » last', () => {
        const options = build().collectionOptions.value;

        expect(options.map((option: { value: string; count: number }) => [option.value, option.count])).toEqual([['c1', 2], ['c2', 1], [NO_COLLECTION, 1]]);
    });

    it('is empty when no product shown has a collection', () => {
        expect(build([product('a', 't1', null)]).collectionOptions.value).toEqual([]);
    });

    it('keeps the products of the chosen collections', () => {
        const filters = build();
        filters.collectionIds.value = ['c1'];

        expect(ids(filters)).toEqual(['a', 'c']);
    });

    it('keeps the products without collection', () => {
        const filters = build();
        filters.collectionIds.value = [NO_COLLECTION, 'c2'];

        expect(ids(filters)).toEqual(['b', 'd']);
    });

    it('combines with the category', () => {
        const filters = build();
        filters.collectionIds.value = ['c1'];
        filters.categoryIds.value = ['t2'];

        expect(ids(filters)).toEqual(['c']);
    });

    it('counts as filtering and is cleared by reset', () => {
        const filters = build();
        filters.collectionIds.value = ['c1'];
        expect(filters.filtering.value).toBe(true);

        filters.reset();
        expect(filters.collectionIds.value).toEqual([]);
        expect(filters.filtering.value).toBe(false);
    });

    it('is reset when the kind changes', async () => {
        const filters = build();
        filters.collectionIds.value = ['c1'];
        filters.kind.value = 'supply';
        await nextTick();

        expect(filters.collectionIds.value).toEqual([]);
    });

    it('reads the query of a saved link', () => {
        open('?collection=c2&collection=none');

        expect(ids(build())).toEqual(['b', 'd']);
    });
});

describe('useProductFilters tags', () => {
    beforeEach(() => open());

    function tagged() {
        const filters = build();
        filters.categoryIds.value = ['t1', 't2'];
        filters.collectionIds.value = ['c1', NO_COLLECTION];
        return filters;
    }

    it('has one tag per picked category and collection', () => {
        expect(tagged().tags.value.map((tag: { kind: string; value: string }) => [tag.kind, tag.value])).toEqual([['category', 't1'], ['category', 't2'], ['collection', 'c1'], ['collection', NO_COLLECTION]]);
    });

    it('removes a collection tag only', () => {
        const filters = tagged();
        filters.removeTag({ kind: 'collection', value: 'c1' });

        expect(filters.collectionIds.value).toEqual([NO_COLLECTION]);
        expect(filters.categoryIds.value).toEqual(['t1', 't2']);
    });

    it('removes a category tag only', () => {
        const filters = tagged();
        filters.removeTag({ kind: 'category', value: 't1' });

        expect(filters.categoryIds.value).toEqual(['t2']);
        expect(filters.collectionIds.value).toEqual(['c1', NO_COLLECTION]);
    });

    it('removes a variant tag only', () => {
        const filters = tagged();
        filters.variants.value = ['Mat', 'Brillant'];
        filters.removeTag({ kind: 'variant', value: 'Mat' });

        expect(filters.variants.value).toEqual(['Brillant']);
        expect(filters.collectionIds.value).toEqual(['c1', NO_COLLECTION]);
    });

    it('clears every tag', () => {
        const filters = tagged();
        filters.clearTags();

        expect([filters.categoryIds.value, filters.collectionIds.value, filters.variants.value]).toEqual([[], [], []]);
    });
});
