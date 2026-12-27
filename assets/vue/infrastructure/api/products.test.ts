import { describe, expect, it, vi } from 'vitest';

const api = { post: vi.fn(() => Promise.resolve({})) };
vi.mock('../useApi.ts', () => ({ useApi: () => api }));

const { designProduct } = await import('./products.ts');

describe('designProduct', () => {
    it('creates a design when no design is attached', async () => {
        await designProduct('p1', { designId: null });
        expect(api.post).toHaveBeenLastCalledWith('/api/products/p1/design', {});
    });

    it('attaches even when no design is chosen yet, so the API refuses it', async () => {
        await designProduct('p1', { designId: '' });
        expect(api.post).toHaveBeenLastCalledWith('/api/products/p1/attach-design', { designId: '' });
    });
});
