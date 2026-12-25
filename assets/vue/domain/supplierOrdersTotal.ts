import type { SupplierOrder } from './supplierOrder.ts';

export function listedTotal(orders: Pick<SupplierOrder, 'total' | 'currency'>[]): { total: number; currency: SupplierOrder['currency'] } | undefined {
    const [first] = orders;
    if (!first || orders.some((order) => order.currency !== first.currency)) return undefined;
    return { total: orders.reduce((sum, order) => sum + order.total, 0), currency: first.currency };
}
