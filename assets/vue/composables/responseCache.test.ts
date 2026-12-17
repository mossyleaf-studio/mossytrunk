import { beforeEach, describe, expect, it, vi } from 'vitest';
import { deferred, env, preloadWith, reply, setup, sentHeaders } from './useApiHarness.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('./useNavigation.js', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

beforeEach(setup);

describe('load', () => {
    it('fills the ref from the preload once and removes it', async () => {
        const element = preloadWith({ '/a': { from: 'preload' } });
        const target = { value: null };

        await env.api.load('/a', target);

        expect(target.value).toEqual({ from: 'preload' });
        expect(env.fetchMock).not.toHaveBeenCalled();
        expect(element.remove).toHaveBeenCalledOnce();
    });

    it('shows the cached response at once and refreshes it quietly', async () => {
        await env.api.load('/a', { value: null });
        expect(env.begin).toHaveBeenCalledTimes(1);

        const refresh = deferred();
        env.fetchMock.mockImplementationOnce(() => refresh.promise);
        const target = { value: null };
        const loading = env.api.load('/a', target);

        expect(target.value).toEqual({ ok: true });
        refresh.resolve(reply({ ok: 'newer' }));
        await loading;
        expect(target.value).toEqual({ ok: 'newer' });
        expect(env.begin).toHaveBeenCalledTimes(1);
    });

    it('keeps the newer url data when the older load answers last', async () => {
        const first = deferred();
        const second = deferred();
        env.fetchMock.mockImplementationOnce(() => first.promise).mockImplementationOnce(() => second.promise);
        const target = { value: null };

        const loadingFirst = env.api.load('/a', target);
        const loadingSecond = env.api.load('/b', target);
        second.resolve(reply({ from: 'b' }));
        await loadingSecond;
        first.resolve(reply({ from: 'a' }));
        await loadingFirst;

        expect(target.value).toEqual({ from: 'b' });
    });

    it('never assigns data fetched before a write that succeeded during the revalidation', async () => {
        await env.api.load('/a', { value: null });
        const stale = deferred();
        env.fetchMock.mockImplementationOnce(() => stale.promise);
        const target = { value: null };
        const revalidating = env.api.load('/a', target);

        await env.api.post('/w', {});
        env.fetchMock.mockImplementationOnce(async () => reply({ from: 'after' }));
        const reloading = env.api.load('/a', target);
        stale.resolve(reply({ from: 'before' }));
        await Promise.all([revalidating, reloading]);

        expect(target.value).toEqual({ from: 'after' });
    });

    it('fills a ref whose first load was overtaken by a write', async () => {
        const pending = deferred();
        env.fetchMock.mockImplementationOnce(() => pending.promise);
        const target = { value: null };
        const failure = { value: null };

        const loading = env.api.load('/a', target, failure);
        await env.api.post('/w', { x: 1 });
        pending.resolve(reply({ from: 'a' }));
        await loading;

        expect(target.value).toEqual({ ok: true });
    });

    it('takes the data a write refreshed when it overtook the load', async () => {
        const pending = deferred();
        env.fetchMock.mockImplementationOnce(() => pending.promise);
        const target = { value: null };

        const loading = env.api.load('/a', target);
        env.fetchMock.mockImplementationOnce(async () => reply({ data: null, refreshed: { '/a': { from: 'refreshed' } } }, { headers: { 'X-Refreshed': '1' } }));
        await env.api.post('/w', {});
        pending.resolve(reply({ from: 'before' }));
        await loading;

        expect(target.value).toEqual({ from: 'refreshed' });
        expect(env.fetchMock).toHaveBeenCalledTimes(2);
    });

    it('shares one fetch between concurrent loads of the same url', async () => {
        await Promise.all([env.api.load('/a', { value: null }), env.api.load('/a', { value: null })]);

        expect(env.fetchMock).toHaveBeenCalledOnce();
    });

    it('keeps at most 50 responses, dropping the least recently used', async () => {
        for (let index = 0; index <= 50; index += 1) await env.api.load(`/u${index}`, { value: null });

        const evicted = { value: null };
        const refresh = deferred();
        env.fetchMock.mockImplementationOnce(() => refresh.promise);
        const loadingEvicted = env.api.load('/u0', evicted);
        expect(evicted.value).toBeNull();
        refresh.resolve(reply({ ok: true }));
        await loadingEvicted;

        const kept = { value: null };
        const loadingKept = env.api.load('/u50', kept);
        expect(kept.value).toEqual({ ok: true });
        await loadingKept;
    });

    it('forgets the preload and the loaded urls on a Turbo visit', async () => {
        preloadWith({ '/a': { n: 1 }, '/b': { n: 2 } });
        await env.api.load('/a', { value: null });
        env.listeners['turbo:visit']();

        await env.api.post('/w', {});
        expect(sentHeaders(0)['X-Refresh']).toBeUndefined();

        await env.api.load('/b', { value: null });
        expect(env.fetchMock).toHaveBeenCalledTimes(2);
    });
});

