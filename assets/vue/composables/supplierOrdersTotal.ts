import type { SupplierOrder } from '../types/supplierOrder.ts';
import { formatCents } from './useMoney.ts';

export function listedTotal(orders: Pick<SupplierOrder, 'total' | 'currency'>[]): string | undefined {
    const [first] = orders;
    if (!first || orders.some((order) => order.currency !== first.currency)) return undefined;
    return formatCents(orders.reduce((sum, order) => sum + order.total, 0), first.currency);
}
