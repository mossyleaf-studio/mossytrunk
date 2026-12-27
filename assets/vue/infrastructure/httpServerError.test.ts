import { beforeEach, describe, expect, it } from 'vitest';
import { env, failure, setup } from './useApiHarness.ts';

beforeEach(setup);

describe('server error', () => {
    it.each([
        [500, JSON.stringify({ title: 'An error occurred', status: 500, detail: 'Internal Server Error' })],
        [502, '<html>Bad Gateway</html>'],
        [503, JSON.stringify({ title: 'Service Unavailable' })],
        [504, ''],
        [500, JSON.stringify({ violations: [{ propertyPath: 'name', title: 'Required' }] })],
    ])('ignores the body of a %i and leaves the general message: %s', async (status, body) => {
        env.fetchMock.mockImplementation(async () => new Response(body, { status }));

        for (const send of [() => env.api.put('/w', {}), () => env.api.get('/a')]) {
            const error = await failure(send());

            expect(error).toMatchObject({ message: '', status, code: 'unknown', violations: [] });
        }
    });
});
