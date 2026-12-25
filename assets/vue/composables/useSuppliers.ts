import { computed, ref } from 'vue';
import { useApi } from '../infrastructure/useApi.ts';

export type Supplier = { id: string; name: string };

export function useSuppliers() {
    const api = useApi();
    const suppliers = ref<Supplier[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/suppliers', suppliers, loadError);
    }

    const save = (id: string | null | undefined, payload: Record<string, unknown>) => (id ? api.put(`/api/suppliers/${id}`, payload) : api.post('/api/suppliers', payload));
    const options = computed(() => suppliers.value.map((supplier) => ({ value: supplier.id, label: supplier.name })));

    return { suppliers, loadError, options, load, save };
}
