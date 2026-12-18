import { useApi } from './useApi.ts';

export function useReferenceSuggestion() {
    const api = useApi();

    const suggestReference = async (name: string, typeId: string | null | undefined): Promise<string> => {
        if (name.trim() === '') return '';
        const query = new URLSearchParams({ name, typeId: typeId ?? '' });
        return (await api.peek<{ reference: string }>(`/api/products/reference-suggestion?${query}`)).reference;
    };

    return { suggestReference };
}
