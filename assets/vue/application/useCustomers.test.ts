import { beforeEach, describe, expect, it, vi } from 'vitest';

const calls: unknown[][] = [];
const created = { id: 'c', name: 'Ada' };
let refusal: Error | null = null;
const api = {
    load: async (url: string) => calls.push(['load', url]),
    post: async (url: string) => {
        calls.push(['post', url]);
        if (refusal) throw refusal;
        return created;
    },
};
vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => api }));

const { useCustomers } = await import('./useCustomers.ts');

describe('createAndReload', () => {
    beforeEach(() => {
        calls.length = 0;
        refusal = null;
    });

    it('saves, reloads the list and returns the new customer', async () => {
        await expect(useCustomers().createAndReload({ name: 'Ada' } as never)).resolves.toBe(created);
        expect(calls).toEqual([['post', '/api/customers'], ['load', '/api/customers']]);
    });

    it('does not reload when the customer is refused', async () => {
        refusal = new Error('refused');
        await expect(useCustomers().createAndReload({ name: '' } as never)).rejects.toBe(refusal);
        expect(calls).toEqual([['post', '/api/customers']]);
    });
});
