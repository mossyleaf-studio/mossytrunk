import { beforeEach, describe, expect, it, vi } from 'vitest';
import { env, failure, reply, setup } from './useApiHarness.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('../composables/useNavigation.ts', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

beforeEach(setup);

describe('payload', () => {
    it('keeps every violation of a path', async () => {
        const violations = [{ propertyPath: 'name', title: 'Required' }, { propertyPath: 'name', message: 'Too short' }, { propertyPath: 'price', title: 'Low' }];
        env.fetchMock.mockImplementationOnce(async () => reply({ violations }, { status: 422 }));

        const error = await failure(env.api.post('/w', {}));

        expect(error.fieldErrors).toEqual({ name: 'Required Too short', price: 'Low' });
    });

    it('fails on a successful answer that is not JSON', async () => {
        env.fetchMock.mockImplementationOnce(async () => new Response('<html></html>', { status: 200 }));

        const error = await failure(env.api.get('/a'));

        expect(error).toBeInstanceOf(env.ApiError);
        expect(error.status).toBe(200);
        expect(error.message).toBe('common.error');
    });

    it('fails on an empty 200 and keeps the plain error of a non-JSON 502', async () => {
        env.fetchMock.mockImplementationOnce(async () => new Response('', { status: 200 }));
        expect((await failure(env.api.peek('/a'))).message).toBe('common.error');

        env.fetchMock.mockImplementationOnce(async () => new Response('Bad gateway', { status: 502 }));
        const error = await failure(env.api.get('/a'));
        expect(error.status).toBe(502);
    });
});
