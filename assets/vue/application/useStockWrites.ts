import { restockProduct } from '../infrastructure/api/stock.ts';

export function useStockWrites() {
    return { restock: restockProduct };
}
