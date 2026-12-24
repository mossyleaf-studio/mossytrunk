import { describe, expect, it, vi } from 'vitest';

const put = vi.fn();
const forget = vi.fn();
const update = vi.fn();
let session: { newProductPage: boolean } | null = null;

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({ put }) }));
vi.mock('../application/useNavigation.ts', () => ({ forgetVisitedPages: forget }));
vi.mock('../infrastructure/useSession.ts', () => ({ useSession: () => session, updateSession: update }));

const { useProductPagePreference } = await import('./useProductPagePreference.ts');

describe('useProductPagePreference', () => {
    it('reads the choice of the session, the current page when there is none', () => {
        expect(useProductPagePreference().saved).toBe(false);

        session = { newProductPage: true };

        expect(useProductPagePreference().saved).toBe(true);
    });

    it('keeps the session and forgets the pages visited before only once the choice is saved', async () => {
        put.mockRejectedValueOnce(new Error('offline'));
        await expect(useProductPagePreference().choose(true)).rejects.toThrow('offline');
        expect(update).not.toHaveBeenCalled();
        expect(forget).not.toHaveBeenCalled();

        await useProductPagePreference().choose(true);

        expect(put).toHaveBeenLastCalledWith('/api/me/product-page', { newProductPage: true });
        expect(update).toHaveBeenCalledExactlyOnceWith({ newProductPage: true });
        expect(forget).toHaveBeenCalledOnce();
    });
});
