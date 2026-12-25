export interface Totalled {
    id: string;
    total: number;
    profit: number;
    refundedAt: string | null;
}

export function sumOrders(orders: Totalled[]) {
    const counted = orders.filter((order) => !order.refundedAt);
    return {
        total: counted.reduce((sum, order) => sum + order.total, 0),
        profit: counted.reduce((sum, order) => sum + order.profit, 0),
    };
}

export function sumChecked(orders: Totalled[], ids: readonly string[]) {
    const checked = new Set(ids);
    return sumOrders(orders.filter((order) => checked.has(order.id)));
}

export const hasUnknownCosts = (orders: { unknownCosts: number }[]): boolean => orders.some((order) => order.unknownCosts > 0);
