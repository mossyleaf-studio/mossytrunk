import { computed, ref } from 'vue';
import { activeOf, type Category } from '../domain/product.ts';
import { loadCategories } from '../infrastructure/api/categories.ts';

const categories = ref<Category[]>([]);

const activeCategories = computed(() => activeOf(categories.value));

export function useCategories() {
    const load = async () => {
        await loadCategories(categories);
    };

    return { categories, activeCategories, load };
}
