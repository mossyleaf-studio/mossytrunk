import { computed, ref } from 'vue';
import { useApi } from './useApi.ts';
import { equally, proportionally } from './cents.ts';

export const SUPPLIER_ORDER_STATUSES = {
    ordered: { label: 'purchasing.status.ordered', tone: 'warning' },
    received: { label: 'purchasing.status.received', tone: 'success' },
};

export function useSuppliers() {
    const api = useApi();
    const suppliers = ref([]);
    const loadError = ref(null);

    async function load() {
        await api.load('/api/suppliers', suppliers, loadError);
    }

    const save = (id, payload) => (id ? api.put(`/api/suppliers/${id}`, payload) : api.post('/api/suppliers', payload));
    const options = computed(() => suppliers.value.map((supplier) => ({ value: supplier.id, label: supplier.name })));

    return { suppliers, loadError, options, load, save };
}

export function useSupplierOrders() {
    const api = useApi();
    const orders = ref([]);
    const loadError = ref(null);

    async function load() {
        await api.load('/api/supplier-orders', orders, loadError);
    }

    return {
        orders,
        loadError,
        load,
        loadOne: (id, target, failure) => api.load(`/api/supplier-orders/${id}`, target, failure),
        create: (payload) => api.post('/api/supplier-orders', payload),
        update: (id, payload) => api.put(`/api/supplier-orders/${id}`, payload),
        remove: (id) => api.del(`/api/supplier-orders/${id}`),
        receive: (id, lines) => api.post(`/api/supplier-orders/${id}/reception`, { lines }),
        merge: (id, absorbedId) => api.post(`/api/supplier-orders/${id}/merge`, { orderId: absorbedId }),
        list: () => api.get('/api/supplier-orders'),
    };
}

export function landedCosts(lines, discount, deliveryFees) {
    if (lines.length === 0) return [];
    const prices = lines.map((line) => line.totalPrice ?? 0);
    const discounts = proportionally(discount ?? 0, prices);
    const fees = equally(deliveryFees ?? 0, lines.length);
    return prices.map((price, index) => price - discounts[index] + fees[index]);
}

export const lineLabel = (product, variant) => (variant ? `${product.displayName} — ${variant}` : product.displayName);
