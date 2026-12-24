import { computed, ref, shallowRef, type Ref } from 'vue';
import { t } from '../i18n/index.js';
import type { Order, OrderSummary, PlacedOrder } from '../domain/order.ts';
import type { SalesChannel } from '../domain/channel.ts';
import { isOrder, isOrderSummaries } from '../infrastructure/payloadGuards.ts';
import { useApi } from '../infrastructure/useApi.ts';
import { queryText } from '../application/useQueryState.ts';

type Payload = Record<string, unknown>;

export function useOrders() {
    const api = useApi();
    const orders = shallowRef<OrderSummary[]>([]);
    const loadError = ref<Error | null>(null);
    const eventFilter = queryText('event');

    async function load() {
        const query = eventFilter.value ? `?eventId=${encodeURIComponent(eventFilter.value)}` : '';
        await api.load(`/api/orders${query}`, orders, loadError, isOrderSummaries);
    }

    const place = (payload: Payload) => api.post<PlacedOrder>('/api/orders', payload);
    const removeSelected = (orderIds: string[]) => api.post<{ deleted: number }>('/api/orders/deletion', { orderIds });
    const addSupplies = (orderIds: string[], payload: Payload) => api.post('/api/orders/supplies', { orderIds, ...payload });
    const recomputeCharges = (orderIds: string[]) => api.post<{ updated: number }>('/api/orders/charges', { orderIds });
    const fillMissingCosts = () => api.post<{ filled: number }>('/api/orders/missing-costs');
    const missingCosts = computed(() => orders.value.some((order) => order.unknownCosts > 0));

    return { orders, loadError, eventFilter, load, place, removeSelected, addSupplies, recomputeCharges, fillMissingCosts, missingCosts };
}

export function useCheckedChannel(orders: Ref<{ id: string; channelId?: string | null }[]>, checkedIds: Ref<string[]>, channels: Ref<SalesChannel[]>) {
    const channelIds = computed(() => {
        const checked = new Set(checkedIds.value);
        return [...new Set(orders.value.filter((order) => checked.has(order.id)).map((order) => order.channelId ?? null))];
    });
    const channel = computed(() => (channelIds.value.length === 1 ? channels.value.find((candidate) => candidate.id === channelIds.value[0]) ?? null : null));
    const supplyBlocker = computed(() => {
        if (channelIds.value.length > 1) return t('orders.supplies.severalChannels');
        if (!channel.value) return t('orders.supplies.noChannel');
        if (channel.value.supplies.length === 0) return t('orders.supplies.noneOnChannel', { channel: channel.value.name });
        return null;
    });

    return { channel, supplyBlocker };
}

export function useOrder(orderId: string) {
    const api = useApi();
    const order = ref<Order | null>(null);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load(`/api/orders/${orderId}`, order, loadError, isOrder);
    }

    const remove = () => api.del(`/api/orders/${orderId}`);
    const refund = () => api.post(`/api/orders/${orderId}/refund`);
    const identifyLine = (lineId: string, payload: Payload) => api.put(`/api/orders/${orderId}/lines/${lineId}/product`, payload);
    const markLineOutsideCatalogue = (lineId: string) => api.put(`/api/orders/${orderId}/lines/${lineId}/outside-catalogue`);
    const splitLine = (lineId: string, payload: Payload) => api.post(`/api/orders/${orderId}/lines/${lineId}/split`, payload);
    const mergeWith = (otherOrderId: string) => api.post(`/api/orders/${orderId}/merge`, { orderId: otherOrderId });
    const candidates = () => api.get(`/api/orders/${orderId}/merge-candidates`);
    const addSupply = (payload: Payload) => api.post('/api/orders/supplies', { orderIds: [orderId], ...payload });
    const removeSupply = (supplyLineId: string) => api.del(`/api/orders/${orderId}/supplies/${supplyLineId}`);

    const stamp = (payload: Payload) => api.put(`/api/orders/${orderId}/postage`, payload);
    const annotate = (payload: Payload) => api.put(`/api/orders/${orderId}/note`, payload);
    const grantDiscount = (payload: Payload) => api.post(`/api/orders/${orderId}/discounts`, payload);
    const withdrawDiscount = (ruleId: string) => api.del(`/api/orders/${orderId}/discounts/${ruleId}`);

    return { order, loadError, load, remove, refund, identifyLine, markLineOutsideCatalogue, splitLine, mergeWith, candidates, addSupply, removeSupply, stamp, annotate, grantDiscount, withdrawDiscount };
}
