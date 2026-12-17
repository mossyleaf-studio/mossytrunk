import { beforeEach, describe, expect, it, vi } from 'vitest';
import { deferred, env, reply, setup, sentHeaders } from './useApiHarness.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('./useNavigation.js', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

beforeEach(setup);

describe('writes', () => {
    it('clears memory and asks for a refresh of the loaded urls', async () => {
        await env.api.load('/a', { value: null });
        await env.api.load('/b', { value: null });
        await env.api.load('/b', { value: null });
        env.fetchMock.mockClear();

        await env.api.post('/w', { x: 1 });

        expect(JSON.parse(sentHeaders(0)['X-Refresh'])).toEqual(['/a', '/b']);
        const refresh = deferred();
        env.fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loading = env.api.load('/a', target);
        expect(target.value).toBeNull();
        refresh.resolve(reply({ ok: true }));
        await loading;
    });

    it('returns the data and hands the refreshed responses to the next loads', async () => {
        await env.api.load('/a', { value: null });
        env.fetchMock.mockImplementationOnce(async () =>
            reply({ data: { id: 7 }, refreshed: { '/a': { fresh: true } } }, { headers: { 'X-Refreshed': '1' } }),
        );

        const result = await env.api.post('/w', {});
        env.fetchMock.mockClear();
        const target = { value: null };
        await env.api.load('/a', target);

        expect(result).toEqual({ id: 7 });
        expect(target.value).toEqual({ fresh: true });
        expect(env.fetchMock).not.toHaveBeenCalled();
    });

    it('returns the payload when the server sent no refreshed responses', async () => {
        env.fetchMock.mockImplementationOnce(async () => reply({ id: 3 }));

        expect(await env.api.post('/w', {})).toEqual({ id: 3 });
    });

    it('does not cache a GET that started before a write', async () => {
        const stale = deferred();
        env.fetchMock.mockImplementationOnce(() => stale.promise);
        const loading = env.api.load('/a', { value: null });

        await env.api.post('/w', {});
        stale.resolve(reply({ stale: true }));
        await loading;

        const refresh = deferred();
        env.fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loadingAgain = env.api.load('/a', target);
        expect(target.value).toBeNull();
        refresh.resolve(reply({ ok: true }));
        await loadingAgain;
    });

    it('keeps the cache when a write fails', async () => {
        await env.api.load('/a', { value: null });
        env.fetchMock.mockImplementationOnce(async () => reply({ detail: 'no' }, { status: 422 }));
        await expect(env.api.post('/w', {})).rejects.toBeInstanceOf(env.ApiError);

        const refresh = deferred();
        env.fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loading = env.api.load('/a', target);
        expect(target.value).toEqual({ ok: true });
        refresh.resolve(reply({ ok: true }));
        await loading;
    });
});

