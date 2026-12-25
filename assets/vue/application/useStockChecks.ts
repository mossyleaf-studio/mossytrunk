import { ref } from 'vue';
import type { StockCheck } from '../domain/stock.ts';
import { dismissDiscrepancy, loadStockChecks } from '../infrastructure/api/stock.ts';

export function useStockChecks(eventId: string) {
    const checks = ref<StockCheck[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadStockChecks(eventId, checks, loadError);
    };

    return { checks, loadError, load, dismiss: dismissDiscrepancy };
}
