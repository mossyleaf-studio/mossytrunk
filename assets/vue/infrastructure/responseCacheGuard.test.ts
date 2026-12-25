import { beforeEach, describe, expect, it, vi } from 'vitest';
import { env, preloadWith, reply, setup } from './useApiHarness.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('../application/useNavigation.ts', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

beforeEach(setup);

const isList = (data: unknown): data is number[] => Array.isArray(data);

describe('load with a guard', () => {
    it('fills the ref with a payload the guard accepts', async () => {
        env.fetchMock.mockImplementationOnce(async () => reply([1, 2]));
        const target = { value: [] as number[] };

        await env.api.load('/a', target, undefined, isList);

        expect(target.value).toEqual([1, 2]);
    });

    it('keeps the ref and reports the failure when the payload is refused', async () => {
        const target = { value: [] as number[] };
        const failure = { value: null as Error | null };

        await env.api.load('/a', target, failure, isList);

        expect(target.value).toEqual([]);
        expect(failure.value?.message).toBe('common.error');
    });

    it('throws when the payload is refused and there is no failure ref', async () => {
        await expect(env.api.load('/a', { value: [] as number[] }, undefined, isList)).rejects.toThrow('common.error');
    });

    it('does not keep a refused payload in memory', async () => {
        await env.api.load('/a', { value: [] as number[] }, { value: null }, isList);
        env.fetchMock.mockImplementationOnce(async () => reply([3]));
        const target = { value: [] as number[] };

        await env.api.load('/a', target, undefined, isList);

        expect(target.value).toEqual([3]);
        expect(env.fetchMock).toHaveBeenCalledTimes(2);
    });

    it('ignores a preload the guard refuses and asks the server', async () => {
        preloadWith({ '/a': { not: 'a list' } });
        env.fetchMock.mockImplementationOnce(async () => reply([4]));
        const target = { value: [] as number[] };

        await env.api.load('/a', target, undefined, isList);

        expect(target.value).toEqual([4]);
    });
});
