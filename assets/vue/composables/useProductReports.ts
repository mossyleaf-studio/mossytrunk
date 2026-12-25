import { computed, ref } from 'vue';
import type { ProductsAnalysis, ProductsReport } from '../domain/productReport.ts';
import { useApi } from '../infrastructure/useApi.ts';
import { firstError } from '../application/loadErrors.ts';
import { queryText } from '../application/useQueryState.ts';

export const LAST_TWELVE_MONTHS = '12m';
export const SINCE_THE_START = 'all';
export const VIEWS = ['palmares', 'decisions', 'concentration', 'matrix', 'stock', 'events'];

export function useProductReports() {
    const api = useApi();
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

    const query = () => `?period=${encodeURIComponent(period.value)}`;
    const loadReport = () => api.load(`/api/reports/products${query()}`, report, reportError);
    const loadAnalysis = () => api.load(`/api/reports/products/analysis${query()}`, analysis, analysisError);
    const loadAll = () => Promise.all([loadReport(), loadAnalysis()]);

    return { period, productId, view, report, analysis, loadError, loadAll };
}
