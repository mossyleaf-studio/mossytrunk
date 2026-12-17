import { describe, expect, it, vi } from 'vitest';

const api = { post: vi.fn(() => Promise.resolve({})) };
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
