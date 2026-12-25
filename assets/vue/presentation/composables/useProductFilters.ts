import { computed, ref, watch } from 'vue';
import { queryFlag, queryList, queryText } from '../../application/useQueryState.ts';
import { toggleIds } from './useCheckedRange.ts';
import { normalize } from './useSearch.ts';
import { holds, partsOf } from '../../domain/variantLabel.ts';
import { t } from '../../i18n/index.js';
import type { Product, Category } from '../../domain/product.ts';

const MISSING_COST_PARAM = 'purchase-price';
const STOCK_PARAM = 'stock';

export const KINDS = { article: 'article', supply: 'supply' };

export type FilterKind = 'category' | 'collection' | 'variant';

type FilterableProduct = Pick<Product, 'id' | 'categoryId' | 'collectionId' | 'collectionName' | 'kind' | 'archived' | 'variants' | 'buyingPrice' | 'lowStock' | 'displayName' | 'reference'>;
type FilterableCategory = Pick<Category, 'id' | 'name' | 'variants'>;

export interface FilterOption {
    value: string;
    label: string;
    count: number;
    color?: string | undefined;
}

type Reading<T> = { readonly value: T };
export const NO_COLLECTION = 'none';

const collectionKey = (product: FilterableProduct) => product.collectionId ?? NO_COLLECTION;

export function useProductFilters<P extends FilterableProduct>(allProducts: Reading<P[]>, categories: Reading<FilterableCategory[]>, activeCategories: Reading<FilterableCategory[]>, colors: Reading<Map<string, string>>) {
    const kind = queryText('kind', KINDS.article);
    const ofKind = computed(() => allProducts.value.filter((product) => product.kind === kind.value));
    const archived = queryFlag('archived', 'yes');
    const archivedCount = computed(() => ofKind.value.filter((product) => product.archived).length);
    const products = computed(() => ofKind.value.filter((product) => product.archived === archived.value));
    const categoryIds = queryList('category');
    const collectionIds = queryList('collection');
    const variants = queryList('variant');
    const search = queryText('search');
    const missingCost = queryFlag(MISSING_COST_PARAM, 'missing');
    const missingCostCount = computed(() => products.value.filter((product) => product.buyingPrice === 0).length);
    const lowStock = queryFlag(STOCK_PARAM, 'low');
    const lowStockCount = computed(() => products.value.filter((product) => product.lowStock).length);
    const selectedIds = ref<string[]>([]);
    const categoriesOfKind = computed(() => {
        const categoriesInKind = new Set(ofKind.value.map((product) => product.categoryId));
        const categoriesInUse = new Set(allProducts.value.map((product) => product.categoryId));
        return (archived.value ? categories.value : activeCategories.value).filter((category) => categoriesInKind.has(category.id) || !categoriesInUse.has(category.id));
    });

    const categoryOptions = computed((): FilterOption[] => categoriesOfKind.value.map((category) => ({
        value: category.id,
        label: category.name,
        color: colors.value.get(category.name),
        count: products.value.filter((product) => product.categoryId === category.id).length,
    })));
    const collectionOptions = computed((): FilterOption[] => {
        const named = new Map(products.value.flatMap((product): [string, string][] => (product.collectionId ? [[product.collectionId, product.collectionName ?? '']] : [])));
        if (named.size === 0) return [];
        const options = [...named].sort((a, b) => a[1].localeCompare(b[1])).map(([value, label]) => ({ value, label }));
        if (products.value.some((product) => !product.collectionId)) options.push({ value: NO_COLLECTION, label: t('products.filters.noCollection') });
        return options.map((option) => ({ ...option, count: products.value.filter((product) => collectionKey(product) === option.value).length }));
    });
    const variantOptions = computed((): FilterOption[] => {
        const chosen = categories.value.filter((category) => categoryIds.value.includes(category.id));
        const typed = chosen.flatMap((category) => partsOf(products.value.filter((product) => product.categoryId === category.id).flatMap((product) => product.variants), category.variants, 1));
        return [...new Set([...chosen.flatMap((category) => category.variants), ...typed])].map((name) => ({
            value: name,
            label: name,
            count: products.value.filter((product) => product.variants.some((label) => holds(label, name))).length,
        }));
    });

    watch(variantOptions, (options) => {
        const known = new Set(options.map((option) => option.value));
        if (variants.value.some((variant) => !known.has(variant))) variants.value = variants.value.filter((variant) => known.has(variant));
    });
    watch([archived, kind], () => {
        categoryIds.value = [];
        collectionIds.value = [];
        selectedIds.value = [];
    });

    const hasSelectedVariant = (product: FilterableProduct) => variants.value.length === 0 || product.variants.some((label) => variants.value.some((part) => holds(label, part)));

    const filtered = computed(() => {
        const needle = normalize(search.value.trim());
        return products.value.filter((product) => {
            if (categoryIds.value.length > 0 && !categoryIds.value.includes(product.categoryId)) return false;
            if (collectionIds.value.length > 0 && !collectionIds.value.includes(collectionKey(product))) return false;
            if (!hasSelectedVariant(product)) return false;
            if (missingCost.value && product.buyingPrice !== 0) return false;
            if (lowStock.value && !product.lowStock) return false;
            return needle === '' || normalize(`${product.displayName} ${product.reference}`).includes(needle);
        });
    });

    const selectedSet = computed(() => new Set(selectedIds.value));
    const allVisibleSelected = computed(() => filtered.value.length > 0 && filtered.value.every((product) => selectedSet.value.has(product.id)));

    const hiddenSelectedCount = computed(() => {
        const listed = new Set(filtered.value.map((product) => product.id));
        return selectedIds.value.filter((id) => !listed.has(id)).length;
    });

    const toggleAllVisible = () => {
        selectedIds.value = toggleIds(selectedIds.value, filtered.value.map((product) => product.id), !allVisibleSelected.value);
    };

    const tags = computed((): (FilterOption & { kind: FilterKind })[] => [
        ...categoryOptions.value.filter((option) => categoryIds.value.includes(option.value)).map((option) => ({ ...option, kind: 'category' as const })),
        ...collectionOptions.value.filter((option) => collectionIds.value.includes(option.value)).map((option) => ({ ...option, kind: 'collection' as const })),
        ...variantOptions.value.filter((option) => variants.value.includes(option.value)).map((option) => ({ ...option, kind: 'variant' as const })),
    ]);
    const removeTag = (tag: { kind: FilterKind; value: string }) => {
        if (tag.kind === 'category') categoryIds.value = categoryIds.value.filter((id) => id !== tag.value);
        else if (tag.kind === 'collection') collectionIds.value = collectionIds.value.filter((id) => id !== tag.value);
        else variants.value = variants.value.filter((variant) => variant !== tag.value);
    };
    const clearTags = () => {
        categoryIds.value = [];
        collectionIds.value = [];
        variants.value = [];
    };
    const filtering = computed(() => search.value !== '' || categoryIds.value.length > 0 || collectionIds.value.length > 0 || variants.value.length > 0 || missingCost.value || lowStock.value);
    const reset = () => {
        search.value = '';
        missingCost.value = false;
        lowStock.value = false;
        clearTags();
    };

    const clearSelection = () => { selectedIds.value = []; };

    return { kind, archived, archivedCount, categoriesOfKind, categoryIds, categoryOptions, collectionIds, collectionOptions, variantOptions, tags, removeTag, clearTags, filtering, reset, variants, search, missingCost, missingCostCount, lowStock, lowStockCount, filtered, selectedIds, hiddenSelectedCount, allVisibleSelected, toggleAllVisible, clearSelection };
}
