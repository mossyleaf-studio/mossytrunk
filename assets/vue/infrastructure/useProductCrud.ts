import type { Ref } from 'vue';
import type { ProductDetail } from '../domain/product.ts';
import { isProductDetail } from './payloadGuards.ts';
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
        loadOne: (id: string, target: Ref<ProductDetail | null>, failure: Ref<Error | null>) => api.load(`/api/products/${id}`, target, failure, isProductDetail),
    };
}
