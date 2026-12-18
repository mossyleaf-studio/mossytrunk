import { computed, ref } from 'vue';
import type { ProductType } from '../types/product.ts';
import { useApi } from './useApi.ts';

const types = ref<ProductType[]>([]);

const activeTypes = computed(() => types.value.filter((type) => !type.archived));

interface TypeChanges {
    name: string;
    color: string;
    code: string | null;
    variants: string[];
    prefixesNames: boolean;
    archivedVariants: string[];
}

export function useProductTypes() {
    const api = useApi();

    async function load() {
        await api.load('/api/product-types', types);
    }

    async function create(name: string, color: string, code: string | null = null, variants: string[] = [], prefixesNames = true) {
        const type = await api.post('/api/product-types', { name, color, code, variants, prefixesNames });
        await load();
        return type;
    }

    const update = (id: string, { name, color, code, variants, prefixesNames, archivedVariants }: TypeChanges) => api.put(`/api/product-types/${id}`, { name, color, code, variants, prefixesNames, archivedVariants }).then(load);
    const archive = (id: string) => api.put(`/api/product-types/${id}/archive`).then(load);
    const restore = (id: string) => api.del(`/api/product-types/${id}/archive`).then(load);
    const remove = (id: string) => api.del(`/api/product-types/${id}`).then(load);
    const renameVariant = (id: string, from: string, to: string) => api.post(`/api/product-types/${id}/variant-renaming`, { from, to }).then(load);

    const typeOf = (typeId: string) => types.value.find((type) => type.id === typeId);
    const allVariantsOf = (typeId: string): string[] => typeOf(typeId)?.variants ?? [];
    const variantsOf = (typeId: string): string[] => allVariantsOf(typeId).filter((variant) => !typeOf(typeId)?.archivedVariants.includes(variant));

    async function suggestCode(name: string): Promise<string> {
        if (name.trim() === '') return '';
        return (await api.peek<{ code: string }>(`/api/product-types/code-suggestion?${new URLSearchParams({ name })}`)).code;
    }

    return { types, activeTypes, load, create, update, archive, restore, remove, renameVariant, variantsOf, allVariantsOf, suggestCode };
}
