import { ref } from 'vue';
import type { StockHistoryItem } from '../domain/product.ts';
import { loadProductStock } from '../infrastructure/api/stock.ts';

export function useProductStock(productId: string) {
    const items = ref<StockHistoryItem[] | null>(null);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadProductStock(productId, items, loadError);
    };

    return { items, loadError, load };
}
