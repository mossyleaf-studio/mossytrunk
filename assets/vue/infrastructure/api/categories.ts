import type { Ref } from 'vue';
import type { CategoryChangesPayload, CategoryPayload, VariantRenamingPayload } from '../../domain/category.ts';
import type { Category } from '../../domain/product.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/categories';

export const loadCategories = (target: Ref<Category[]>) => api.load(url, target);
export const createCategory = ({ name, color, code, variants, prefixesNames, usualPrices }: CategoryPayload) => api.post<{ id: string }>(url, { name, color, code, variants, prefixesNames, usualPrices });
export const updateCategory = (id: string, { name, color, code, variants, prefixesNames, archivedVariants, usualPrices }: CategoryChangesPayload) =>
    api.put(`${url}/${id}`, { name, color, code, variants, prefixesNames, archivedVariants, usualPrices });
export const archiveCategory = (id: string) => api.put(`${url}/${id}/archive`);
export const restoreCategory = (id: string) => api.del(`${url}/${id}/archive`);
export const deleteCategory = (id: string) => api.del(`${url}/${id}`);
export const renameCategoryVariant = (id: string, payload: VariantRenamingPayload) => api.post(`${url}/${id}/variant-renaming`, payload);
export const loadCodeSuggestion = async (name: string): Promise<string> => (await api.peek<{ code: string }>(`${url}/code-suggestion?${new URLSearchParams({ name })}`)).code;
