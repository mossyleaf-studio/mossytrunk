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

    const activeProducts = computed(() => products.value.filter((product) => !product.archived));
    const articles = computed(() => products.value.filter((product) => product.kind !== 'supply'));
    const activeArticles = computed(() => articles.value.filter((product) => !product.archived));
    const activeSupplies = computed(() => products.value.filter((product) => product.kind === 'supply' && !product.archived));

    return { products, activeProducts, articles, activeArticles, activeSupplies, loading, loadError, load };
}
