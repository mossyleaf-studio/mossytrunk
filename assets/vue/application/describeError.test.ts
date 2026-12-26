import { describe, expect, it, vi } from 'vitest';
import { ApiError } from '../infrastructure/http.ts';
import { describeError } from './describeError.ts';

vi.mock('../i18n/index.ts', () => ({ t: (key: string) => key }));

describe('describeError', () => {
    it.each([
        ['timeout', 'common.timeout'],
        ['timeoutWrite', 'common.timeoutWrite'],
        ['offline', 'common.offline'],
        ['unknown', 'common.error'],
    ] as const)('says the text of the code %s', (code, message) => {
        expect(describeError(new ApiError('', undefined, [], code))).toEqual({ message });
    });

    it('links an expired session to the sign-in page', () => {
        expect(describeError(new ApiError('', 401, [], 'sessionExpired'))).toEqual({
            message: 'common.sessionExpired',
            link: { href: '/login', label: 'common.signIn' },
        });
    });

    it.each([new ApiError('Stock insuffisant', 422), new Error('Stock insuffisant')])('keeps the message of an error without a code', (error) => {
        expect(describeError(error)).toEqual({ message: 'Stock insuffisant' });
    });
});
