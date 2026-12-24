import { computed, ref, shallowRef } from 'vue';
import type { Product } from '../domain/product.ts';
import { isProducts } from '../infrastructure/payloadGuards.ts';
import { useApi } from '../infrastructure/useApi.ts';

export function useProducts() {
    const api = useApi();
    const products = shallowRef<Product[]>([]);
    const pending = ref(0);
    const loading = computed(() => pending.value > 0);
    const loadError = ref<Error | null>(null);

    async function load() {
        pending.value += 1;
        try {
            await api.load('/api/products', products, loadError, isProducts);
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
