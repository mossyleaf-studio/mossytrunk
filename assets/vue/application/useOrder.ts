import { ref } from 'vue';
import type { Order } from '../domain/order.ts';
import { loadOrder } from '../infrastructure/api/orders.ts';

export function useOrder() {
    const order = ref<Order | null>(null);
    const loadError = ref<Error | null>(null);
    const load = async (id: string) => {
        await loadOrder(id, order, loadError);
    };

    return { order, loadError, load };
}
