import { beforeEach, describe, expect, it, vi } from 'vitest';
import { deferred, env, reply, setup } from './useApiHarness.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('../composables/useNavigation.ts', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

beforeEach(setup);

describe('load failure', () => {
    it('reports a failed load in the failure ref and clears it on the next success', async () => {
        env.fetchMock.mockResolvedValueOnce(reply({ detail: 'down' }, { status: 500 }));
        const target = { value: [] };
        const failure = { value: null as Error | null };

        await env.api.load('/a', target, failure);

        expect(failure.value?.message).toBe('down');
        expect(target.value).toEqual([]);

        await env.api.load('/a', target, failure);

        expect(failure.value).toBeNull();
    });

    it('ignores the failure of a load that another load of the same target has replaced', async () => {
        const slowFailure = deferred();
        env.fetchMock.mockImplementationOnce(() => slowFailure.promise);
        const target = { value: null };
        const failure = { value: null as Error | null };

        const outdated = env.api.load('/b', target, failure);
        await env.api.load('/a', target, failure);
        slowFailure.resolve(reply({ detail: 'down' }, { status: 500 }));
        await outdated;

        expect(failure.value).toBeNull();
        expect(target.value).toEqual({ ok: true });
    });

    it('keeps the failure until the retry succeeds', async () => {
        env.fetchMock.mockResolvedValueOnce(reply({ detail: 'down' }, { status: 500 }));
        const failure = { value: null as Error | null };
        await env.api.load('/a', { value: null }, failure);
        const retry = deferred();
        env.fetchMock.mockImplementationOnce(() => retry.promise);

        const retrying = env.api.load('/a', { value: null }, failure);
        expect(failure.value?.message).toBe('down');
        retry.resolve(reply({ ok: true }));
        await retrying;

        expect(failure.value).toBeNull();
    });

    it('keeps the shown data and still throws when a quiet refresh fails', async () => {
        await env.api.load('/a', { value: null });
        env.fetchMock.mockResolvedValueOnce(reply({ detail: 'down' }, { status: 500 }));
        const target = { value: null };
        const failure = { value: null as Error | null };

        await expect(env.api.load('/a', target, failure)).rejects.toThrow('down');

        expect(target.value).toEqual({ ok: true });
        expect(failure.value).toBeNull();
    });
});
