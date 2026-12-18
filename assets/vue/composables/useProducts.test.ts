import { describe, expect, it, vi } from 'vitest';

const api = { post: vi.fn(() => Promise.resolve({})), load: vi.fn(() => Promise.resolve()) };
vi.mock('./useApi.ts', () => ({ useApi: () => api }));

const { useProducts } = await import('./useProducts.js');

describe('designProduct', () => {
    it('creates a design when no design is attached', () => {
        useProducts().designProduct('p1', { gabaritId: 'g1', designId: null });
        expect(api.post).toHaveBeenLastCalledWith('/api/products/p1/design', { gabaritId: 'g1' });
    });

    it('attaches even when no design is chosen yet, so the API refuses it', () => {
        useProducts().designProduct('p1', { gabaritId: 'g1', designId: '' });
        expect(api.post).toHaveBeenLastCalledWith('/api/products/p1/attach-design', { designId: '', gabaritId: 'g1' });
    });
});

describe('loading', () => {
    it('stays true until every concurrent load has settled', async () => {
        const settle: Array<() => void> = [];
        api.load.mockImplementation(() => new Promise<void>((resolve) => settle.push(resolve)));
        const { loading, load } = useProducts();

        const first = load();
        const second = load();
        settle[0]();
        await first;
        expect(loading.value).toBe(true);

        settle[1]();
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
