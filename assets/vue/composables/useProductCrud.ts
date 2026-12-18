import type { Ref } from 'vue';
import { useApi } from './useApi.ts';

type Payload = Record<string, unknown>;

export function useProductCrud() {
    const api = useApi();

    return {
        create: (payload: Payload) => api.post('/api/products', payload),
        update: (id: string, payload: Payload) => api.put(`/api/products/${id}`, payload),
        remove: (id: string) => api.del(`/api/products/${id}`),
        archive: (id: string) => api.put(`/api/products/${id}/archive`),
        restore: (id: string) => api.del(`/api/products/${id}/archive`),
        loadOne: (id: string, target: Ref, failure: Ref) => api.load(`/api/products/${id}`, target, failure),
    };
}
