import { chooseProductPage } from '../infrastructure/api/products.ts';
import { updateSession, useSession } from '../infrastructure/useSession.ts';
import { forgetVisitedPages } from './useNavigation.ts';

export function useProductPagePreference() {
    async function choose(newProductPage: boolean): Promise<void> {
        await chooseProductPage(newProductPage);
        updateSession({ newProductPage });
        forgetVisitedPages();
    }

    return { saved: useSession()?.newProductPage ?? false, choose };
}
