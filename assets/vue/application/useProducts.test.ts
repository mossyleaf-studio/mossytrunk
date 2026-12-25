import { describe, expect, it, vi } from 'vitest';
import { present } from '../domain/present.ts';

const api = { load: vi.fn(() => Promise.resolve()) };
vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => api }));

const { useProducts } = await import('./useProducts.ts');

describe('loading', () => {
    it('stays true until every concurrent load has settled', async () => {
        const settle: Array<() => void> = [];
        api.load.mockImplementation(() => new Promise<void>((resolve) => settle.push(resolve)));
        const { loading, load } = useProducts();

        const first = load();
        const second = load();
        present(settle[0])();
        await first;
        expect(loading.value).toBe(true);

        present(settle[1])();
        await second;
        expect(loading.value).toBe(false);
    });

    it('goes back to false when a load fails', async () => {
        api.load.mockRejectedValueOnce(new Error('offline'));
        const { loading, load } = useProducts();

        await expect(load()).rejects.toThrow('offline');
        expect(loading.value).toBe(false);
    });
});
