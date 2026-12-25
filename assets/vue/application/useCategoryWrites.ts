import { archiveCategory, createCategory, deleteCategory, loadCodeSuggestion, renameCategoryVariant, restoreCategory, updateCategory } from '../infrastructure/api/categories.ts';
import { useCategories } from './useCategories.ts';

export const suggestedCode = async (name: string): Promise<string> => (name.trim() === '' ? '' : loadCodeSuggestion(name));

export function useCategoryWrites() {
    const { load } = useCategories();
    const reloading = <A extends unknown[], R>(write: (...args: A) => Promise<R>) => async (...args: A): Promise<R> => {
        const result = await write(...args);
        await load();
        return result;
    };

    return {
        create: reloading(createCategory),
        update: reloading(updateCategory),
        archive: reloading(archiveCategory),
        restore: reloading(restoreCategory),
        remove: reloading(deleteCategory),
        renameVariant: reloading(renameCategoryVariant),
        suggestCode: suggestedCode,
        reload: load,
    };
}
