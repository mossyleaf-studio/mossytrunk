import { describe, expect, it, vi } from 'vitest';

const api = { post: vi.fn(() => Promise.resolve({})), load: vi.fn(() => Promise.resolve()), peek: vi.fn(() => Promise.resolve({ reference: 'REF-1' })) };
vi.mock('./useApi.ts', () => ({ useApi: () => api }));

const { useProducts } = await import('./useProducts.ts');
const { useProductDesign } = await import('./useProductDesign.ts');
const { useReferenceSuggestion } = await import('./useReferenceSuggestion.ts');

describe('designProduct', () => {
    it('creates a design when no design is attached', () => {
        useProductDesign().designProduct('p1', { formatId: 'g1', designId: null });
        expect(api.post).toHaveBeenLastCalledWith('/api/products/p1/design', { formatId: 'g1' });
    });

    it('attaches even when no design is chosen yet, so the API refuses it', () => {
        useProductDesign().designProduct('p1', { formatId: 'g1', designId: '' });
        expect(api.post).toHaveBeenLastCalledWith('/api/products/p1/attach-design', { designId: '', formatId: 'g1' });
    });
});

describe('suggestReference', () => {
    it('asks nothing for a blank name', async () => {
        expect(await useReferenceSuggestion().suggestReference('  ', 't1')).toBe('');
        expect(api.peek).not.toHaveBeenCalled();
    });

    it('asks for the reference of a name and a category', async () => {
        expect(await useReferenceSuggestion().suggestReference('Aurore', null)).toBe('REF-1');
        expect(api.peek).toHaveBeenLastCalledWith('/api/products/reference-suggestion?name=Aurore&categoryId=');
    });
});

describe('derived lists', () => {
    it('keeps active articles apart from supplies', () => {
        const { products, activeArticles, activeSupplies, activeProducts } = useProducts();
        products.value = [
            { id: 'a', kind: 'article', archived: false },
            { id: 'b', kind: 'article', archived: true },
            { id: 'c', kind: 'supply', archived: false },
        ] as never[];

        expect(activeArticles.value.map((product: { id: string }) => product.id)).toEqual(['a']);
        expect(activeSupplies.value.map((product: { id: string }) => product.id)).toEqual(['c']);
        expect(activeProducts.value.map((product: { id: string }) => product.id)).toEqual(['a', 'c']);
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
