import { computed, ref } from 'vue';
import type { OrderCheckItem } from '../domain/order.ts';
import { checkProgress, ordersLeft, withChecked } from '../domain/orderCheck.ts';
import { checkOrder, loadOrdersToCheck, uncheckOrder } from '../infrastructure/api/orders.ts';
import { useToast } from './useToast.ts';

export function useOrderCheck(eventId: string) {
    const toast = useToast();
    const orders = ref<OrderCheckItem[]>([]);
    const loadError = ref<Error | null>(null);
    const saving = ref(new Set<string>());
    const toCheckOnly = ref(false);
    const visible = computed(() => ordersLeft(orders.value, toCheckOnly.value));
    const progress = computed(() => checkProgress(orders.value));
    const load = async () => {
        await loadOrdersToCheck(eventId, orders, loadError);
    };

    async function toggle(order: OrderCheckItem) {
        if (saving.value.has(order.id)) return;
        const checked = !order.checked;
        orders.value = withChecked(orders.value, order.id, checked);
        saving.value = new Set([...saving.value, order.id]);
        const saved = await toast.attempt(() => (checked ? checkOrder(order.id) : uncheckOrder(order.id)));
        if (!saved) orders.value = withChecked(orders.value, order.id, !checked);
        saving.value = new Set([...saving.value].filter((id) => id !== order.id));
    }

    return { orders, loadError, load, saving, toCheckOnly, visible, progress, toggle };
}
