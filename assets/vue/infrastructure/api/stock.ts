import type { Ref } from 'vue';
import type { StockHistoryItem } from '../../domain/product.ts';
import type { CountedLinePayload, StockCheck, StockEntryPayload, StockSheetLine } from '../../domain/stock.ts';
import { isStockHistory } from '../payloadGuards.ts';
import { useApi } from '../useApi.ts';

const api = useApi();

export const restockProduct = (payload: StockEntryPayload) => api.post('/api/stock/restock', payload);
export const loadProductStock = (productId: string, target: Ref<StockHistoryItem[] | null>, failure: Ref<Error | null>) => api.load(`/api/products/${productId}/stock`, target, failure, isStockHistory);
export const loadStockSheet = (eventId: string, target: Ref<StockSheetLine[]>, failure: Ref<Error | null>) => api.load(`/api/events/${eventId}/stock-sheet`, target, failure);
export const loadStockChecks = (eventId: string, target: Ref<StockCheck[]>, failure: Ref<Error | null>) => api.load(`/api/events/${eventId}/stock-checks`, target, failure);
export const takeStockCheck = (eventId: string, items: CountedLinePayload[]) => api.post(`/api/events/${eventId}/stock-checks`, { items });
export const dismissDiscrepancy = (checkId: string, lineId: string) => api.post(`/api/stock-checks/${checkId}/lines/${lineId}/dismissal`);
