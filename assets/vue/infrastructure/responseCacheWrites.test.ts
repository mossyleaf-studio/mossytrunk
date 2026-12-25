import { beforeEach, describe, expect, it, vi } from 'vitest';
import { deferred, env, reply, setup } from './useApiHarness.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('../application/useNavigation.ts', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

beforeEach(setup);

describe('load overtaken by a write', () => {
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

    it('fills a ref whose load was overtaken by two writes', async () => {
        const pending = deferred();
        const retry = deferred();
        env.fetchMock
            .mockImplementationOnce(() => pending.promise)
            .mockImplementationOnce(async () => reply({}))
            .mockImplementationOnce(() => retry.promise)
            .mockImplementationOnce(async () => reply({}))
            .mockImplementationOnce(async () => reply({ from: 'last' }));
        const target = { value: null };

        const loading = env.api.load('/a', target);
        await env.api.post('/w', {});
        pending.resolve(reply({ from: 'before' }));
        await vi.waitFor(() => expect(env.fetchMock).toHaveBeenCalledTimes(3));
        await env.api.post('/w', {});
        retry.resolve(reply({ from: 'stale' }));
        await loading;

        expect(target.value).toEqual({ from: 'last' });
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
});

describe('writes answering out of order', () => {
    it('keeps the refreshed responses of the newer write when the older one answers last', async () => {
        const older = deferred();
        env.fetchMock
            .mockImplementationOnce(() => older.promise)
            .mockImplementationOnce(async () => reply({ data: {}, refreshed: { '/a': { from: 'newer' } } }, { headers: { 'X-Refreshed': '1' } }));

        const first = env.api.post('/w', {});
        await env.api.post('/w', {});
        older.resolve(reply({ data: {}, refreshed: { '/a': { from: 'older' } } }, { headers: { 'X-Refreshed': '1' } }));
        await first;
        const target = { value: null };
        await env.api.load('/a', target);

        expect(target.value).toEqual({ from: 'newer' });
    });
});
