import { ref } from 'vue';
import { useApi } from '../infrastructure/useApi.ts';
import type { Customer, CustomerPayload } from '../domain/customer.ts';

export function useCustomers() {
    const api = useApi();
    const customers = ref<Customer[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/customers', customers, loadError);
    }

    const save = (id: string | undefined, payload: CustomerPayload) => (id ? api.put(`/api/customers/${id}`, payload) : api.post('/api/customers', payload));
    const remove = (id: string) => api.del(`/api/customers/${id}`);

    return { customers, loadError, load, save, remove };
}
