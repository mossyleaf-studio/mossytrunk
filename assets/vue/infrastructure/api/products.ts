import type { Ref } from 'vue';
import type { Product, ProductChoice, ProductDetail } from '../../domain/product.ts';
import type { ChannelPricePayload, DesignChoice, MoveVariantPayload, ProductBatchPayload, ProductPayload, SellingPricePayload } from '../../domain/productPayload.ts';
import { isProductChoices, isProductDetail, isProducts } from '../payloadGuards.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/products';

export const loadProducts = (target: Ref<Product[]>, failure: Ref<Error | null>) => api.load(url, target, failure, isProducts);
export const loadProductChoices = (target: Ref<ProductChoice[]>, failure: Ref<Error | null>) => api.load(`${url}/choices`, target, failure, isProductChoices);
export const loadProduct = (id: string, target: Ref<ProductDetail | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}`, target, failure, isProductDetail);
export const createProduct = (payload: ProductPayload) => api.post<{ id: string }>(url, payload);
export const updateProduct = (id: string, payload: ProductPayload) => api.put(`${url}/${id}`, payload);
export const deleteProduct = (id: string) => api.del(`${url}/${id}`);
export const archiveProduct = (id: string) => api.put(`${url}/${id}/archive`);
export const restoreProduct = (id: string) => api.del(`${url}/${id}/archive`);
export const batchUpdateProducts = (payload: ProductBatchPayload) => api.post<{ updated: number }>(`${url}/batch`, payload);
export const deleteProducts = (productIds: string[]) => api.post<{ deleted: number }>(`${url}/deletion`, { productIds });
export const moveProductVariant = (id: string, payload: MoveVariantPayload) => api.post(`${url}/${id}/move-variant`, payload);
export const saveProductPrice = (id: string, changeId: string | null | undefined, payload: SellingPricePayload) => (changeId
    ? api.put(`${url}/${id}/prices/${changeId}`, payload)
    : api.post(`${url}/${id}/prices`, payload));
export const forgetProductPrice = (id: string, changeId: string) => api.del(`${url}/${id}/prices/${changeId}`);
export const saveChannelPrice = (id: string, channelId: string, payload: ChannelPricePayload) => api.put(`${url}/${id}/channel-prices/${channelId}`, payload);
export const designProduct = (id: string, { designId }: DesignChoice) => (designId != null
    ? api.post<{ designId: string }>(`${url}/${id}/attach-design`, { designId })
    : api.post<{ designId: string }>(`${url}/${id}/design`, {}));

export async function loadReferenceSuggestion(name: string, categoryId: string | null | undefined): Promise<string> {
    const query = new URLSearchParams({ name, categoryId: categoryId ?? '' });
    return (await api.peek<{ reference: string }>(`${url}/reference-suggestion?${query}`)).reference;
}

