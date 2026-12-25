import { computed, ref, shallowRef } from 'vue';
import type { OrderSummary } from '../domain/order.ts';
import { hasUnknownCosts } from '../domain/orderTotals.ts';
import { addOrdersSupplies, deleteOrders, fillMissingCosts, loadOrders, placeOrder, recomputeOrderCharges } from '../infrastructure/api/orders.ts';
import { queryText } from './useQueryState.ts';

export function useOrders() {
    const orders = shallowRef<OrderSummary[]>([]);
    const loadError = ref<Error | null>(null);
    const eventFilter = queryText('event');
    const load = async () => {
        await loadOrders(eventFilter.value, orders, loadError);
    };
    const missingCosts = computed(() => hasUnknownCosts(orders.value));

    return { orders, loadError, eventFilter, load, missingCosts, place: placeOrder, removeSelected: deleteOrders, addSupplies: addOrdersSupplies, recomputeCharges: recomputeOrderCharges, fillMissingCosts };
}
