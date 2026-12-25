import { describe, expect, it } from 'vitest';
import { isReady, type ServiceConnection } from './service.ts';

const connection: ServiceConnection = { values: {}, salesContext: 'online', unknownItems: 'link_by_hand', configured: true, authorized: false, accountName: null, itemsToLink: 0 };

describe('isReady', () => {
    it.each([
        ['not added', false, null, false],
        ['access incomplete', false, { ...connection, configured: false }, false],
        ['configured without a consent page', false, connection, true],
        ['consent page not yet authorized', true, connection, false],
        ['authorized', true, { ...connection, authorized: true }, true],
    ])('%s', (_, authorizes, given, ready) => {
        expect(isReady({ authorizes, connection: given })).toBe(ready);
    });
});
