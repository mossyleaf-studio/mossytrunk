import { describe, expect, it, vi } from 'vitest';
import { useCategories } from './useCategories.ts';

const put = vi.fn(async () => {});

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({ put, load: async () => {} }) }));

describe('category update', () => {
    it('sends the usual prices', async () => {
        const changes = { name: 'Print', color: '#000000', code: 'PR', variants: ['A4'], prefixesNames: true, archivedVariants: [], usualPrices: { A4: 1500 } };

        await useCategories().update('c1', changes);

        expect(put).toHaveBeenCalledWith('/api/categories/c1', changes);
    });
});
