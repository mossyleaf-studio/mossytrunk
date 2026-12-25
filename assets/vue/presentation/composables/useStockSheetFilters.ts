import { computed, ref, type Ref } from 'vue';
import { soldOrCounted, startsSoldOnly, type StockCounts, type StockSheetLine } from '../../domain/stock.ts';
import { normalize } from './useSearch.ts';

export function useStockSheetFilters(sheet: Ref<StockSheetLine[]>, counts: StockCounts) {
    const search = ref('');
    const chosen = ref<boolean | null>(null);
    const soldOnly = computed({
        get: () => chosen.value ?? startsSoldOnly(sheet.value),
        set: (value: boolean) => {
            chosen.value = value;
        },
    });
    const visible = computed(() => {
        const needle = normalize(search.value.trim());
        const kept = soldOnly.value ? soldOrCounted(sheet.value, counts) : sheet.value;
        return kept.filter((line) => needle === '' || normalize(line.label).includes(needle));
    });

    return { search, soldOnly, visible };
}
