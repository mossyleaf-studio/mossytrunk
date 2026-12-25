import { describe, expect, it, vi } from 'vitest';

const api = { peek: vi.fn(() => Promise.resolve({ reference: 'REF-1' })) };
vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => api }));

const { suggestedReference } = await import('./useReferenceSuggestion.ts');

describe('suggestedReference', () => {
    it('asks nothing for a blank name', async () => {
        expect(await suggestedReference('  ', 't1')).toBe('');
        expect(api.peek).not.toHaveBeenCalled();
    });

    it('asks for the reference of a name and a category', async () => {
        expect(await suggestedReference('Aurore', null)).toBe('REF-1');
        expect(api.peek).toHaveBeenLastCalledWith('/api/products/reference-suggestion?name=Aurore&categoryId=');
    });
});
