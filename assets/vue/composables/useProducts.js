import { computed, ref, shallowRef } from 'vue';
import { useApi } from './useApi.ts';

export function useProducts() {
    const api = useApi();
    const products = shallowRef([]);
    const pending = ref(0);
    const loading = computed(() => pending.value > 0);
    const loadError = ref(null);

    async function load() {
        pending.value += 1;
        try {
            await api.load('/api/products', products, loadError);
        } finally {
            pending.value -= 1;
        }
    }

    const create = (payload) => api.post('/api/products', payload);
    const update = (id, payload) => api.put(`/api/products/${id}`, payload);
    const batchUpdate = (payload) => api.post('/api/products/batch', payload);
    const removeSelected = (productIds) => api.post('/api/products/deletion', { productIds });
    const moveVariant = (id, payload) => api.post(`/api/products/${id}/move-variant`, payload);
    const remove = (id) => api.del(`/api/products/${id}`);
    const archive = (id) => api.put(`/api/products/${id}/archive`);
    const restore = (id) => api.del(`/api/products/${id}/archive`);
    const loadOne = (id, target, failure) => api.load(`/api/products/${id}`, target, failure);
    const suggestReference = async (name, typeId) => {
        if (name.trim() === '') return '';
        const query = new URLSearchParams({ name, typeId: typeId ?? '' });
        return (await api.peek(`/api/products/reference-suggestion?${query}`)).reference;
    };
    const designProduct = (id, { designId, ...payload }) => (designId != null ? api.post(`/api/products/${id}/attach-design`, { designId, ...payload }) : api.post(`/api/products/${id}/design`, payload));
    const savePrice = (id, changeId, payload) => (changeId ? api.put(`/api/products/${id}/prices/${changeId}`, payload) : api.post(`/api/products/${id}/prices`, payload));
    const forgetPrice = (id, changeId) => api.del(`/api/products/${id}/prices/${changeId}`);

    const activeProducts = computed(() => products.value.filter((product) => !product.archived));
    const articles = computed(() => products.value.filter((product) => product.kind !== 'supply'));
    const activeArticles = computed(() => articles.value.filter((product) => !product.archived));
    const activeSupplies = computed(() => products.value.filter((product) => product.kind === 'supply' && !product.archived));

    return { products, activeProducts, articles, activeArticles, activeSupplies, loading, loadError, load, create, update, batchUpdate, removeSelected, moveVariant, remove, archive, restore, loadOne, suggestReference, designProduct, savePrice, forgetPrice };
}
