import { roundHalfAwayFromZero } from './cents.ts';

export const withChecked = <O extends { id: string; checked: boolean }>(orders: O[], id: string, checked: boolean): O[] => orders
    .map((order) => (order.id === id ? { ...order, checked } : order));

export const ordersLeft = <O extends { checked: boolean }>(orders: O[], toCheckOnly: boolean): O[] => (toCheckOnly ? orders.filter((order) => !order.checked) : orders);

export function checkProgress(orders: { checked: boolean }[]) {
    const total = orders.length;
    const checked = orders.filter((order) => order.checked).length;
    return { checked, total, percent: total ? roundHalfAwayFromZero((checked / total) * 100) : 0, allChecked: total > 0 && checked === total };
}
