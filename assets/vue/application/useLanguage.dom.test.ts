import { beforeEach, describe, expect, it, vi } from 'vitest';

const put = vi.fn();
const visit = vi.fn();
let session: object | null = null;

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({ put }) }));
vi.mock('./useNavigation.ts', () => ({ visit }));
vi.mock('../infrastructure/useSession.ts', () => ({ useSession: () => session }));

const { useLanguage } = await import('./useLanguage.ts');

beforeEach(() => {
    vi.clearAllMocks();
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

    it('stays on the page when saving on the account fails', async () => {
        session = {};
        put.mockRejectedValueOnce(new Error('offline'));

        await expect(useLanguage().choose('fr')).rejects.toThrow('offline');
        expect(visit).not.toHaveBeenCalled();
    });
});
