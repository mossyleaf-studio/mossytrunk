import { useApi } from './useApi.ts';

type Payload = Record<string, unknown>;

export function useProductPrices() {
    const api = useApi();

    return {
        savePrice: (id: string, changeId: string | null | undefined, payload: Payload) => (changeId
            ? api.put(`/api/products/${id}/prices/${changeId}`, payload)
            : api.post(`/api/products/${id}/prices`, payload)),
        forgetPrice: (id: string, changeId: string) => api.del(`/api/products/${id}/prices/${changeId}`),
    };
}
