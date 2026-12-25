import { computed, ref } from 'vue';
import type { Category } from '../domain/product.ts';
import { useApi } from '../infrastructure/useApi.ts';

const categories = ref<Category[]>([]);

const activeCategories = computed(() => categories.value.filter((category) => !category.archived));

interface CategoryChanges {
    name: string;
    color: string;
    code: string | null;
    variants: string[];
    prefixesNames: boolean;
    archivedVariants: string[];
    usualPrices: Record<string, number>;
}

export function useCategories() {
    const api = useApi();

    async function load() {
        await api.load('/api/categories', categories);
    }

    async function create(name: string, color: string, code: string | null = null, variants: string[] = [], prefixesNames = true, usualPrices: Record<string, number> = {}) {
        const category = await api.post('/api/categories', { name, color, code, variants, prefixesNames, usualPrices });
        await load();
        return category;
    }

    const update = (id: string, { name, color, code, variants, prefixesNames, archivedVariants, usualPrices }: CategoryChanges) => api.put(`/api/categories/${id}`, { name, color, code, variants, prefixesNames, archivedVariants, usualPrices }).then(load);
    const archive = (id: string) => api.put(`/api/categories/${id}/archive`).then(load);
    const restore = (id: string) => api.del(`/api/categories/${id}/archive`).then(load);
    const remove = (id: string) => api.del(`/api/categories/${id}`).then(load);
    const renameVariant = (id: string, from: string, to: string) => api.post(`/api/categories/${id}/variant-renaming`, { from, to }).then(load);

    const categoryOf = (categoryId: string) => categories.value.find((category) => category.id === categoryId);
    const allVariantsOf = (categoryId: string): string[] => categoryOf(categoryId)?.variants ?? [];
    const variantsOf = (categoryId: string): string[] => allVariantsOf(categoryId).filter((variant) => !categoryOf(categoryId)?.archivedVariants.includes(variant));

    async function suggestCode(name: string): Promise<string> {
        if (name.trim() === '') return '';
        return (await api.peek<{ code: string }>(`/api/categories/code-suggestion?${new URLSearchParams({ name })}`)).code;
    }

    return { categories, activeCategories, load, create, update, archive, restore, remove, renameVariant, variantsOf, allVariantsOf, suggestCode };
}
