import { computed, type Ref } from 'vue';
import type { AnalysisProduct, ProductsAnalysis } from '../../domain/productReport.ts';
import { QUADRANTS, VERDICTS } from './useProductAnalysis.ts';
import { normalize } from './useSearch.ts';
import { useSort } from './useSort.ts';

const ALL = 'all';

const columns = {
    name: (product: AnalysisProduct) => product.name,
    verdict: (product: AnalysisProduct) => (product.verdict === null ? null : VERDICTS.indexOf(product.verdict)),
    class: (product: AnalysisProduct) => product.class,
    quadrant: (product: AnalysisProduct) => (product.quadrant === null ? null : QUADRANTS.indexOf(product.quadrant)),
    units: (product: AnalysisProduct) => product.units,
    pace: (product: AnalysisProduct) => product.per100Orders,
    margin: (product: AnalysisProduct) => product.margin,
    unitMargin: (product: AnalysisProduct) => product.unitMargin,
    onHand: (product: AnalysisProduct) => product.onHand,
    cover: (product: AnalysisProduct) => product.coverOrders,
};

interface Choices {
    verdict: Ref<string>;
    search: Ref<string>;
    sort: Ref<string>;
    dir: Ref<string>;
}

export function useProductDecisions(analysis: () => ProductsAnalysis, choices: Choices) {
    const verdict = computed({
        get: () => (VERDICTS.some((known) => known === choices.verdict.value) ? choices.verdict.value : ALL),
        set: (value: string) => { choices.verdict.value = value; },
    });
    const filtered = computed(() => {
        const { period, products } = analysis();
        const needle = normalize(choices.search.value.trim());
        return products.filter((product) => (!period.current || verdict.value === ALL || product.verdict === verdict.value)
            && (needle === '' || normalize(`${product.name} ${product.categoryName}`).includes(needle)));
    });
    const sort = computed({
        get: () => (Object.hasOwn(columns, choices.sort.value) ? choices.sort.value : 'margin'),
        set: (value: string) => { choices.sort.value = value; },
    });
    const direction = computed({
        get: () => (choices.dir.value === 'asc' ? 'ascending' as const : 'descending' as const),
        set: (value: 'ascending' | 'descending') => { choices.dir.value = value === 'ascending' ? 'asc' : 'desc'; },
    });
    const { sorted, sortBy, ariaSort } = useSort(filtered, columns, sort, direction);
    const resetFilters = () => {
        choices.search.value = '';
        verdict.value = ALL;
    };

    return { verdict, sorted, sortBy, ariaSort, resetFilters };
}
