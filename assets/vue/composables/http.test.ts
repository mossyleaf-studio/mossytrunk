import { beforeEach, describe, expect, it, vi } from 'vitest';
import { env, failure, reply, setup, sentInit } from './useApiHarness.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('./useNavigation.js', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

beforeEach(setup);

describe('transport', () => {
    it('goes to the login page on a 401 and settles nothing, so no error is toasted', async () => {
        env.fetchMock.mockImplementationOnce(async () => reply({ detail: 'Unauthorized' }, { status: 401 }));
        const settled = vi.fn();

        env.api.get('/a').then(settled, settled);
        await new Promise((resolve) => setTimeout(resolve, 0));

        expect(env.visit).toHaveBeenCalledWith('/login');
        expect(settled).not.toHaveBeenCalled();
    });

    it('keeps the page on a write 401 and fails with a sign-in link', async () => {
        env.fetchMock.mockImplementationOnce(async () => reply({ detail: 'Unauthorized' }, { status: 401 }));

        const error = await failure(env.api.post('/a', { name: 'x' }));

        expect(env.visit).not.toHaveBeenCalled();
        expect(error).toBeInstanceOf(env.ApiError);
        expect(error.status).toBe(401);
        expect(error.message).toBe('common.sessionExpired');
        expect(error.link).toEqual({ href: '/login', label: 'common.signIn' });
    });

    it('treats a read-only POST like a read: redirect on a 401, plain timeout message', async () => {
        env.fetchMock.mockImplementationOnce(async () => { throw new DOMException('timed out', 'TimeoutError'); });
        expect((await failure(env.api.query('/preview'))).message).toBe('common.timeout');

        env.fetchMock.mockImplementationOnce(async () => reply({ detail: 'Unauthorized' }, { status: 401 }));
        env.api.query('/preview').catch(() => {});
        await new Promise((resolve) => setTimeout(resolve, 0));
        expect(env.visit).toHaveBeenCalledWith('/login');
    });

    it('turns a network failure into a translated ApiError', async () => {
        env.fetchMock.mockImplementationOnce(async () => { throw new TypeError('Failed to fetch'); });

        const error = await failure(env.api.get('/a'));

        expect(error).toBeInstanceOf(env.ApiError);
        expect(error.message).toBe('common.offline');
    });

    it('turns a timeout into a translated ApiError', async () => {
        env.fetchMock.mockImplementationOnce(async () => { throw new DOMException('timed out', 'TimeoutError'); });

        const error = await failure(env.api.post('/a'));

        expect(error).toBeInstanceOf(env.ApiError);
        expect(error.message).toBe('common.timeoutWrite');
    });

    it('keeps the plain timeout message for a read', async () => {
        env.fetchMock.mockImplementationOnce(async () => { throw new DOMException('timed out', 'TimeoutError'); });

        const error = await failure(env.api.get('/a'));

        expect(error.message).toBe('common.timeout');
    });

    it.each([
        ['/api/orders', 30000],
        ['/api/services/sumup/import', 180000],
        ['/api/services/website/catalogue/publish', 180000],
        ['/api/services/etsy/references', 180000],
    ])('gives %s a timeout of %i ms', async (url, ms) => {
        const timeout = vi.spyOn(AbortSignal, 'timeout');

        await env.api.get(url);

        expect(timeout).toHaveBeenCalledWith(ms);
        expect(sentInit(0).signal).toBeInstanceOf(AbortSignal);
        timeout.mockRestore();
    });

    it('lets a later load of the same URL go through after a hung request times out', async () => {
        env.fetchMock.mockImplementationOnce(async () => { throw new DOMException('timed out', 'TimeoutError'); });
        const target = { value: null };

        await expect(env.api.load('/a', target)).rejects.toMatchObject({ message: 'common.timeout' });
        await env.api.load('/a', target);

        expect(env.fetchMock).toHaveBeenCalledTimes(2);
        expect(target.value).toEqual({ ok: true });
    });

    it('maps violations to field errors', async () => {
        const violations = [{ propertyPath: 'name', title: 'Required' }, { propertyPath: 'price', message: 'Too low' }];
        env.fetchMock.mockImplementationOnce(async () => reply({ violations }, { status: 422 }));

        const error = await failure(env.api.post('/w', {}));

        expect(error.fieldErrors).toEqual({ name: 'Required', price: 'Too low' });
        expect(error.message).toBe('common.error');
    });

    it('fails on a successful answer that is not JSON', async () => {
        env.fetchMock.mockImplementationOnce(async () => new Response('<html>', { status: 200 }));

        const error = await failure(env.api.get('/a'));

        expect(error).toBeInstanceOf(env.ApiError);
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
        expect(sentInit(0).method).toBe('POST');
    });
});
