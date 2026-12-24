import { describe, expect, it, vi } from 'vitest';

const calls: unknown[][] = [];
const record = (method: string) => (...args: unknown[]) => calls.push([method, ...args]);
vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({ load: record('load'), query: record('query'), put: record('put'), del: record('del') }) }));

const { plannedDays, useCommissionWork } = await import('./useCommissionWork.ts');

describe('plannedDays', () => {
    it('adds the margin, rounds down to a whole day and never goes below the estimate', () => {
        expect([0.5, 1, 1.5, 2, 3, 5, 10].map((days) => plannedDays(days, 40))).toEqual([0.5, 1, 2, 2, 4, 7, 14]);
        expect([0.5, 1, 1.5, 2, 3, 5, 10].map((days) => plannedDays(days, 0))).toEqual([0.5, 1, 1.5, 2, 3, 5, 10]);
    });
});

describe('useCommissionWork', () => {
    it('speaks to the work of its commission', () => {
        const work = useCommissionWork('c');
        work.tick(true);
        work.remove();
        expect(calls).toEqual([['put', '/api/commissions/c/work/done', { done: true }], ['del', '/api/commissions/c/work']]);
    });
});
