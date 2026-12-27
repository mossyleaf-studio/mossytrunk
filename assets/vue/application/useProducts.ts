import { computed, ref, shallowRef } from 'vue';
import { activeOf, type Product } from '../domain/product.ts';
import { loadProducts } from '../infrastructure/api/products.ts';

export function useProducts() {
    const products = shallowRef<Product[]>([]);
    const pending = ref(0);
    const loading = computed(() => pending.value > 0);
    const loadError = ref<Error | null>(null);

    async function load() {
        pending.value += 1;
        try {
            await loadProducts(products, loadError);
        } finally {
            pending.value -= 1;
        }
    }

    const activeProducts = computed(() => activeOf(products.value));
    return { products, activeProducts, loading, loadError, load };
}
