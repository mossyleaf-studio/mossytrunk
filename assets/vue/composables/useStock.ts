import type { Ref } from 'vue';
import { t } from '../i18n/index.js';
import type { StockHistoryItem } from '../domain/product.ts';
import type { StockCheck, StockSheetLine } from '../domain/stock.ts';
import { isStockHistory } from '../infrastructure/payloadGuards.ts';
import { useApi } from '../infrastructure/useApi.ts';

type Payload = Record<string, unknown>;

const LOT_ORIGINS: Record<string, string> = {
    purchase: 'stock.origin.purchase',
    supplier_order: 'stock.origin.supplierOrder',
    correction: 'stock.origin.correction',
    return: 'stock.origin.return',
};

const MOVEMENTS: Record<string, string> = {
    ...LOT_ORIGINS,
    correction: 'stock.movement.surplus',
    sale: 'stock.movement.sale',
    loss: 'stock.movement.loss',
    supply: 'stock.movement.supply',
};

export const lotOriginLabel = (origin: string): string => t(LOT_ORIGINS[origin]);

export const movementLabel = (kind: string): string => t(MOVEMENTS[kind]);

export function useStock() {
    const api = useApi();

    return {
        restock: (payload: Payload) => api.post('/api/stock/restock', payload),
        productStock: (productId: string, target: Ref<StockHistoryItem[] | null>, failure: Ref<Error | null>) => api.load(`/api/products/${productId}/stock`, target, failure, isStockHistory),
        stockSheet: (eventId: string, target: Ref<StockSheetLine[]>, failure: Ref<Error | null>) => api.load(`/api/events/${eventId}/stock-sheet`, target, failure),
        stockChecks: (eventId: string, target: Ref<StockCheck[]>, failure: Ref<Error | null>) => api.load(`/api/events/${eventId}/stock-checks`, target, failure),
        takeStockCheck: (eventId: string, items: { productId: string; variant: string | null; counted: number | null }[]) => api.post(`/api/events/${eventId}/stock-checks`, { items }),
        dismiss: (checkId: string, lineId: string) => api.post(`/api/stock-checks/${checkId}/lines/${lineId}/dismissal`),
    };
}
