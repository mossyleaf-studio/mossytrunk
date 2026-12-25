import { computed, ref } from 'vue';
import type { ProductsAnalysis, ProductsReport } from '../domain/productReport.ts';
import { loadProductsAnalysis, loadProductsReport } from '../infrastructure/api/productReports.ts';
import { firstError } from './loadErrors.ts';
import { queryText } from './useQueryState.ts';

export const LAST_TWELVE_MONTHS = '12m';
export const SINCE_THE_START = 'all';
export const VIEWS: [string, ...string[]] = ['palmares', 'decisions', 'concentration', 'matrix', 'stock', 'events'];

export function useProductReports() {
    const period = queryText('period', LAST_TWELVE_MONTHS);
    const productId = queryText('product');
    const chosenView = queryText('view', VIEWS[0]);
    const view = computed({
        get: () => (VIEWS.includes(chosenView.value) ? chosenView.value : VIEWS[0]),
        set: (value: string) => { chosenView.value = value; },
    });
    const report = ref<ProductsReport | null>(null);
    const analysis = ref<ProductsAnalysis | null>(null);
    const reportError = ref<Error | null>(null);
    const analysisError = ref<Error | null>(null);
    const loadError = firstError(reportError, analysisError);

    const loadAll = () => Promise.all([
        loadProductsReport(period.value, report, reportError),
        loadProductsAnalysis(period.value, analysis, analysisError),
    ]);

    return { period, productId, view, report, analysis, loadError, loadAll };
}
