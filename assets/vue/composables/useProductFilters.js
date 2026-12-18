import { computed, ref, watch } from 'vue';
import { queryFlag, queryList, queryText } from './useQueryState.js';
import { normalize } from './useSearch.js';

const MISSING_COST_PARAM = 'purchase-price';
const STOCK_PARAM = 'stock';

export const KINDS = { article: 'article', supply: 'supply' };

export function useProductFilters(allProducts, types, activeTypes, colors) {
    const kind = queryText('kind', KINDS.article);
    const ofKind = computed(() => allProducts.value.filter((product) => product.kind === kind.value));
    const archived = queryFlag('archived', 'yes');
    const archivedCount = computed(() => ofKind.value.filter((product) => product.archived).length);
    const products = computed(() => ofKind.value.filter((product) => product.archived === archived.value));
    const typeIds = queryList('type');
    const variants = queryList('variant');
    const search = queryText('search');
    const missingCost = queryFlag(MISSING_COST_PARAM, 'missing');
    const missingCostCount = computed(() => products.value.filter((product) => product.buyingPrice === 0).length);
    const lowStock = queryFlag(STOCK_PARAM, 'low');
    const lowStockCount = computed(() => products.value.filter((product) => product.lowStock).length);
    const selectedIds = ref([]);
    const typesOfKind = computed(() => {
        const typesInKind = new Set(ofKind.value.map((product) => product.typeId));
        const typesInUse = new Set(allProducts.value.map((product) => product.typeId));
        return (archived.value ? types.value : activeTypes.value).filter((type) => typesInKind.has(type.id) || !typesInUse.has(type.id));
    });

    const typeOptions = computed(() => typesOfKind.value.map((type) => ({
        value: type.id,
        label: type.name,
        color: colors.value.get(type.name),
        count: products.value.filter((product) => product.typeId === type.id).length,
    })));
    const variantOptions = computed(() => {
        const names = types.value.filter((type) => typeIds.value.includes(type.id)).flatMap((type) => type.variants);
        return [...new Set(names)].map((name) => ({
            value: name,
            label: name,
            count: products.value.filter((product) => product.variants.includes(name)).length,
        }));
    });

    watch(variantOptions, (options) => {
        const known = new Set(options.map((option) => option.value));
        if (variants.value.some((variant) => !known.has(variant))) variants.value = variants.value.filter((variant) => known.has(variant));
    });
    watch([archived, kind], () => {
        typeIds.value = [];
        selectedIds.value = [];
    });

    const hasSelectedVariant = (product) => variants.value.length === 0 || product.variants.some((variant) => variants.value.includes(variant));

    const filtered = computed(() => {
        const needle = normalize(search.value.trim());
        return products.value.filter((product) => {
            if (typeIds.value.length > 0 && !typeIds.value.includes(product.typeId)) return false;
            if (!hasSelectedVariant(product)) return false;
            if (missingCost.value && product.buyingPrice !== 0) return false;
            if (lowStock.value && !product.lowStock) return false;
            return needle === '' || normalize(`${product.displayName} ${product.reference}`).includes(needle);
        });
    });

    const selectedSet = computed(() => new Set(selectedIds.value));
    const allVisibleSelected = computed(() => filtered.value.length > 0 && filtered.value.every((p) => selectedSet.value.has(p.id)));

    function toggleAllVisible() {
        const visible = filtered.value.map((p) => p.id);
        const visibleSet = new Set(visible);
        selectedIds.value = allVisibleSelected.value
            ? selectedIds.value.filter((id) => !visibleSet.has(id))
            : [...new Set([...selectedIds.value, ...visible])];
    }

    const tags = computed(() => [
        ...typeOptions.value.filter((option) => typeIds.value.includes(option.value)).map((option) => ({ ...option, filter: 'type' })),
        ...variantOptions.value.filter((option) => variants.value.includes(option.value)).map((option) => ({ ...option, filter: 'variant' })),
    ]);
    const removeTag = (tag) => {
        if (tag.kind === 'type') typeIds.value = typeIds.value.filter((id) => id !== tag.value);
        else variants.value = variants.value.filter((variant) => variant !== tag.value);
    };
    const clearTags = () => {
        typeIds.value = [];
        variants.value = [];
    };
    const filtering = computed(() => search.value !== '' || typeIds.value.length > 0 || variants.value.length > 0 || missingCost.value || lowStock.value);
    const reset = () => {
        search.value = '';
        missingCost.value = false;
        lowStock.value = false;
        clearTags();
    };

    const clearSelection = () => { selectedIds.value = []; };

    return { kind, archived, archivedCount, typesOfKind, typeIds, typeOptions, variantOptions, tags, removeTag, clearTags, filtering, reset, variants, search, missingCost, missingCostCount, lowStock, lowStockCount, filtered, selectedIds, allVisibleSelected, toggleAllVisible, clearSelection };
}
