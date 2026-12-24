import { useApi } from './useApi.ts';

type Payload = Record<string, unknown>;

export function useProductBatch() {
    const api = useApi();

    return {
        batchUpdate: (payload: Payload) => api.post('/api/products/batch', payload),
        removeSelected: (productIds: string[]) => api.post<{ deleted: number }>('/api/products/deletion', { productIds }),
        moveVariant: (id: string, payload: Payload) => api.post(`/api/products/${id}/move-variant`, payload),
    };
}
