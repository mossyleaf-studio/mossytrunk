import { describe, expect, it, vi } from 'vitest';

vi.mock('./useApi.ts', () => ({ useApi: () => ({}) }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

const { todoRows } = await import('./todoRows.ts');

const step = (label: string, state = 'ongoing') => ({ kind: 'step', state, label, start: '2026-05-01', end: '2026-05-02', release: { id: `r-${label}` } });
const restock = (id: string, state = 'upcoming') => ({ kind: 'restock', id, state, orderBy: '2026-05-01', supplier: { id: 's' } });
const planning = (late: object[], thisWeek: object[] = []) => ({ today: '2026-05-01', releases: [], late, thisWeek });
const dashboard = (productsWithoutCost = 0, productsOutOfStock = 0, productsLowOnStock = 0) => ({ productsWithoutCost, productsOutOfStock, productsLowOnStock });

describe('todoRows', () => {
    it('is empty with nothing due', () => {
        expect(todoRows(planning([]), dashboard())).toEqual([]);
        expect(todoRows(null, null)).toEqual([]);
    });

    it('lists late items before this week ones and flags the late ones', () => {
        const rows = todoRows(planning([step('A', 'late')], [step('B'), restock('x')]), null);
        expect(rows.map((row) => [row.kind, 'late' in row && row.late])).toEqual([['step', true], ['step', false], ['restock', false]]);
    });

    it('skips what is done', () => {
        expect(todoRows(planning([step('A', 'done')], [restock('x', 'done')]), null)).toEqual([]);
    });

    it('caps planning rows at three and sums the others in one row', () => {
        const items = Array.from({ length: 15 }, (_, index) => step(`S${index}`, 'late'));
        const rows = todoRows(planning(items), null);
        expect(rows).toHaveLength(4);
        expect(rows[3]).toMatchObject({ kind: 'more', count: 12 });
    });

    it('adds no overflow row at exactly three items', () => {
        expect(todoRows(planning([step('A'), step('B'), step('C')]), null)).toHaveLength(3);
    });

    it('adds the cost row, then the stock row, after the planning rows', () => {
        const rows = todoRows(planning([step('A')]), dashboard(2, 1, 3));
        expect(rows.map((row) => row.kind)).toEqual(['step', 'cost', 'stock']);
        expect(rows[1]).toMatchObject({ count: 2 });
        expect(rows[2]).toMatchObject({ out: 1, low: 3 });
    });

    it('omits the cost and stock rows when nothing is wrong', () => {
        expect(todoRows(null, dashboard(0, 0, 0))).toEqual([]);
        expect(todoRows(null, dashboard(0, 0, 2)).map((row) => row.kind)).toEqual(['stock']);
    });
});
