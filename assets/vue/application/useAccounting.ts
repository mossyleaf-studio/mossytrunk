import { ref } from 'vue';
import type { UrssafOverview } from '../domain/accounting.ts';
import type { ProductPotential } from '../domain/product.ts';
import { declarePeriod, loadStockPotential, loadUrssaf, ordersExportUrl, setUrssafPeriodicity, withdrawPeriod } from '../infrastructure/api/accounting.ts';
import { firstError } from './loadErrors.ts';

export function useAccounting() {
    const overview = ref<UrssafOverview | null>(null);
    const potential = ref<ProductPotential | null>(null);
    const overviewError = ref<Error | null>(null);
    const potentialError = ref<Error | null>(null);
    const loadError = firstError(overviewError, potentialError);

    async function load(year: number | null = null) {
        await loadUrssaf(year, overview, overviewError);
    }

    const loadPotential = () => loadStockPotential(potential, potentialError);

    return { overview, potential, loadError, load, loadPotential, setPeriodicity: setUrssafPeriodicity, declare: declarePeriod, withdraw: withdrawPeriod, exportUrl: ordersExportUrl };
}
