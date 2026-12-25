import { describe, expect, it, vi } from 'vitest';
import { sessionExpired } from '../infrastructure/http.ts';
import { installSignInRedirect } from './signInRedirect.ts';
import { visit } from './useNavigation.ts';

vi.mock('./useNavigation.ts', () => ({ visit: vi.fn() }));

describe('installSignInRedirect', () => {
    it('goes to sign-in every time a read finds the session expired', () => {
        installSignInRedirect();

        sessionExpired.value++;
        sessionExpired.value++;

        expect(vi.mocked(visit).mock.calls).toEqual([['/login'], ['/login']]);
    });
});
