import { computed, ref, shallowRef } from 'vue';
import { activeOf, articlesOf, suppliesOf, type ProductChoice } from '../domain/product.ts';
import { loadProductChoices } from '../infrastructure/api/products.ts';

export function useProductChoices() {
    const products = shallowRef<ProductChoice[]>([]);
    const loadError = ref<Error | null>(null);
    const load = () => loadProductChoices(products, loadError);

    const articles = computed(() => articlesOf(products.value));
    const activeArticles = computed(() => activeOf(articles.value));
    const activeSupplies = computed(() => activeOf(suppliesOf(products.value)));

    return { products, articles, activeArticles, activeSupplies, loadError, load };
}
