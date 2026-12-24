import { ref, type Ref } from 'vue';
import type { SupplierOrder, SupplierOrderPayload } from '../domain/supplierOrder.ts';
import { isSupplierOrder, isSupplierOrders } from '../infrastructure/payloadGuards.ts';
import { useApi } from '../infrastructure/useApi.ts';

export const SUPPLIER_ORDER_STATUSES = {
    ordered: { label: 'purchasing.status.ordered', tone: 'warning' },
    received: { label: 'purchasing.status.received', tone: 'success' },
};

export function useSupplierOrders() {
    const api = useApi();
    const orders = ref<SupplierOrder[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/supplier-orders', orders, loadError, isSupplierOrders);
    }

    return {
        orders,
        loadError,
        load,
        loadOne: (id: string, target: Ref<SupplierOrder | null>, failure: Ref<Error | null>) => api.load(`/api/supplier-orders/${id}`, target, failure, isSupplierOrder),
        create: (payload: SupplierOrderPayload & { restockId?: string | null }) => api.post('/api/supplier-orders', payload),
        update: (id: string, payload: SupplierOrderPayload) => api.put(`/api/supplier-orders/${id}`, payload),
        remove: (id: string) => api.del(`/api/supplier-orders/${id}`),
        receive: (id: string, lines: unknown) => api.post(`/api/supplier-orders/${id}/reception`, { lines }),
        merge: (id: string, absorbedId: string) => api.post(`/api/supplier-orders/${id}/merge`, { orderId: absorbedId }),
        list: () => api.get<SupplierOrder[]>('/api/supplier-orders'),
    };
}
