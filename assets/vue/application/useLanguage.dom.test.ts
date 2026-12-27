import { beforeEach, describe, expect, it, vi } from 'vitest';

const put = vi.fn();
const visit = vi.fn();
let session: object | null = null;

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({ put }) }));
vi.mock('../i18n/index.ts', () => ({ t: (key: string) => key }));
vi.mock('./useNavigation.ts', () => ({ visit }));
vi.mock('../infrastructure/useSession.ts', () => ({ useSession: () => session }));

const { ApiError } = await import('../infrastructure/http.ts');
const { resetToastsForTests, useToast } = await import('./useToast.ts');
const { useLanguage } = await import('./useLanguage.ts');

beforeEach(() => {
    vi.clearAllMocks();
    resetToastsForTests();
    window.history.replaceState(null, '', '/orders?search=a');
});

describe('useLanguage', () => {
    it('saves the choice on the account and in the cookie, then opens the same page again', async () => {
        session = {};
        const cookie = vi.spyOn(document, 'cookie', 'set');

        await useLanguage().choose('fr');

        expect(cookie).toHaveBeenCalledExactlyOnceWith('locale=fr; path=/; max-age=31536000; SameSite=Lax');
        expect(put).toHaveBeenCalledExactlyOnceWith('/api/me/language', { language: 'fr' }, []);
        expect(visit).toHaveBeenCalledExactlyOnceWith('/orders?search=a');
    });

    it('sends nothing for a signed-out visitor', async () => {
        session = null;

        await useLanguage().choose('en');

        expect(put).not.toHaveBeenCalled();
        expect(visit).toHaveBeenCalledOnce();
    });

    it('says the save failed and leaves the page and the cookie as they were', async () => {
        session = {};
        const cookie = vi.spyOn(document, 'cookie', 'set');
        put.mockRejectedValueOnce(new ApiError('Base indisponible', 500));

        await useLanguage().choose('fr');

        expect(useToast().toasts).toMatchObject([{ type: 'error', message: 'Base indisponible' }]);
        expect(cookie).not.toHaveBeenCalled();
        expect(visit).not.toHaveBeenCalled();
    });

    it('takes the failure message away when the language is chosen again and saved', async () => {
        session = {};
        put.mockRejectedValueOnce(new ApiError('Base indisponible', 500));
        await useLanguage().choose('fr');

        await useLanguage().choose('fr');

        expect(useToast().toasts).toEqual([]);
        expect(visit).toHaveBeenCalledOnce();
    });
});
