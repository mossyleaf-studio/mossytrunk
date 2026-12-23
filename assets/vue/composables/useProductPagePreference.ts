import { useApi } from './useApi.ts';
import { forgetVisitedPages } from './useNavigation.ts';
import { useSession } from './useSession.ts';

export function useProductPagePreference() {
    const api = useApi();

    async function choose(newProductPage: boolean): Promise<void> {
        await api.put('/api/me/product-page', { newProductPage });
        forgetVisitedPages();
    }

    return { saved: useSession()?.newProductPage ?? false, choose };
}
