import type { Ref } from 'vue';
import { loadReferenceSuggestion } from '../infrastructure/api/products.ts';
import { useSuggestion } from './useSuggestion.ts';

export const suggestedReference = async (name: string, categoryId: string | null | undefined): Promise<string> => (name.trim() === '' ? '' : loadReferenceSuggestion(name, categoryId));

export function useReferenceSuggestion(reference: Ref<string>, source: () => [name: string, categoryId: string], options: { follow?: boolean } = {}) {
    return useSuggestion(reference, source, ([name, categoryId]) => suggestedReference(name, categoryId || null), options);
}
