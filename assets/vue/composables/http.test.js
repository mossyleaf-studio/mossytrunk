import { beforeEach, describe, expect, it, vi } from 'vitest';
import { env, reply, setup } from './useApiHarness.js';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('./useNavigation.js', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key) => key }));

beforeEach(setup);

describe('transport', () => {
    it('goes to the login page on a 401 and still throws', async () => {
        env.fetchMock.mockImplementationOnce(async () => reply({ detail: 'Unauthorized' }, { status: 401 }));

        await expect(env.api.get('/a')).rejects.toMatchObject({ status: 401, message: 'Unauthorized' });
        expect(env.visit).toHaveBeenCalledWith('/login');
    });

    it('maps violations to field errors', async () => {
        const violations = [{ propertyPath: 'name', title: 'Required' }, { propertyPath: 'price', message: 'Too low' }];
        env.fetchMock.mockImplementationOnce(async () => reply({ violations }, { status: 422 }));

        const error = await env.api.post('/w', {}).catch((caught) => caught);

        expect(error.fieldErrors).toEqual({ name: 'Required', price: 'Too low' });
        expect(error.message).toBe('common.error');
    });

    it('gives null for a 204', async () => {
        env.fetchMock.mockImplementationOnce(async () => reply(null, { status: 204 }));

        expect(await env.api.get('/a')).toBeNull();
    });

    it('peek sends a GET without the progress bar or the cache', async () => {
        await env.api.peek('/a');
        await env.api.peek('/a');

        expect(env.fetchMock).toHaveBeenCalledTimes(2);
        expect(env.begin).not.toHaveBeenCalled();
    });

    it('query posts and returns the payload', async () => {
        env.fetchMock.mockImplementationOnce(async () => reply({ total: 5 }));

        expect(await env.api.query('/preview', { a: 1 })).toEqual({ total: 5 });
        expect(env.fetchMock.mock.calls[0][1].method).toBe('POST');
    });
});
