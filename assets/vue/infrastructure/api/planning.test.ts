import { describe, expect, it, vi } from 'vitest';

const calls: unknown[][] = [];
const record = (method: string) => (...args: unknown[]) => calls.push([method, ...args]);
vi.mock('../useApi.ts', () => ({ useApi: () => ({ post: record('post'), put: record('put'), del: record('del') }) }));

const { planRelease, removeCommissionWork, saveRestock, tickCommissionWork } = await import('./planning.ts');
const release = { day: '2026-05-10', eventId: null, steps: [] };
const restock = { supplierId: 's', note: null, eventId: 'e', leadDays: 2 };

describe('planning endpoints', () => {
    it('sends a release to its collection or to its design', async () => {
        calls.length = 0;
        await planRelease({ kind: 'collection', id: 'c' }, release);
        await planRelease({ kind: 'design', id: 'd' }, release);
        expect(calls).toEqual([['post', '/api/design-collections/c/release', release], ['post', '/api/designs/d/release', release]]);
    });

    it('creates a new restock and changes an existing one', async () => {
        calls.length = 0;
        await saveRestock(undefined, restock);
        await saveRestock('r', restock);
        expect(calls).toEqual([['post', '/api/restocks', restock], ['put', '/api/restocks/r', restock]]);
    });

    it('speaks to the work of its commission', async () => {
        calls.length = 0;
        await tickCommissionWork('c', true);
        await removeCommissionWork('c');
        expect(calls).toEqual([['put', '/api/commissions/c/work/done', { done: true }], ['del', '/api/commissions/c/work']]);
    });
});
