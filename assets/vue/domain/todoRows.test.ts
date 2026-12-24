import { describe, expect, it, vi } from 'vitest';
import type { AgendaItem, Planning, RestockItem, StepItem, StepState } from './planning.ts';

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({}) }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

const { todoRows } = await import('./todoRows.ts');

const step = (label: string, state: StepState = 'ongoing'): StepItem => ({
    kind: 'step', state, label, days: 1, perDesign: false, waiting: false, duration: 1, done: state === 'done', start: '2026-05-01', end: '2026-05-02',
    release: { id: `r-${label}`, day: '2026-05-10' }, owner: { kind: 'design', id: 'd', name: 'Design' },
});
const restock = (id: string, state: StepState = 'upcoming'): RestockItem => ({
    kind: 'restock', id, state, supplier: { id: 's', name: 'Supplier' }, note: null, day: '2026-05-10', event: { id: 'e', name: 'Event' }, readyBy: '2026-05-08',
    leadDays: 2, orderBy: '2026-05-01', ordered: false, orderedOn: null, supplierOrder: null, past: false,
});
const planning = (late: AgendaItem[], thisWeek: AgendaItem[] = []): Planning => ({ today: '2026-05-01', events: [], releases: [], restocks: [], commissions: [], overdue: [], late, thisWeek, later: [], waiting: [] });
const kindAlerts = (withoutCost = 0, negativeStock = 0, lowStock = 0) => ({ withoutCost, negativeStock, lowStock });
const dashboard = (article = kindAlerts(), supply = kindAlerts()) => ({ alerts: { article, supply } });

describe('todoRows', () => {
    it('is empty with nothing due', () => {
        expect(todoRows(planning([]), dashboard())).toEqual([]);
        expect(todoRows(null, null)).toEqual([]);
    });

    it('lists late items before this week ones and flags the late ones', () => {
        const rows = todoRows(planning([step('A', 'late')], [step('B'), restock('x')]), null);
        expect(rows.map((row) => [row.kind, 'late' in row && row.late])).toEqual([['step', true], ['step', false], ['restock', false]]);
    });

    it('puts one row for all the overdue work first, even with nothing left in the groups', () => {
        const overdue = { kind: 'collection' as const, id: 'r', name: 'Sous-bois', detail: null, event: null, ownerId: 'c', daysLate: 6, steps: [] };

        expect(todoRows({ ...planning([], [step('A')]), overdue: [overdue, overdue] }, null).map((row) => row.kind)).toEqual(['overdue', 'step']);
        expect(todoRows({ ...planning([]), overdue: [overdue] }, null)).toEqual([{ kind: 'overdue', key: 'overdue', late: true, count: 1 }]);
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
        const rows = todoRows(planning([step('A')]), dashboard(kindAlerts(2, 1, 3)));
        expect(rows.map((row) => row.kind)).toEqual(['step', 'cost', 'stock']);
        expect(rows[1]).toMatchObject({ productKind: 'article', count: 2 });
        expect(rows[2]).toMatchObject({ productKind: 'article', out: 1, low: 3 });
    });

    it('splits the cost and stock rows by kind, articles first', () => {
        const rows = todoRows(null, dashboard(kindAlerts(2, 0, 1), kindAlerts(1, 4, 0)));
        expect(rows.map((row) => [row.kind, 'productKind' in row && row.productKind])).toEqual([
            ['cost', 'article'],
            ['cost', 'supply'],
            ['stock', 'article'],
            ['stock', 'supply'],
        ]);
        expect(rows[3]).toMatchObject({ out: 4, low: 0 });
    });

    it('skips the rows of a kind with nothing wrong', () => {
        const rows = todoRows(null, dashboard(kindAlerts(), kindAlerts(1)));
        expect(rows).toEqual([expect.objectContaining({ kind: 'cost', productKind: 'supply', count: 1 })]);
    });

    it('omits the cost and stock rows when nothing is wrong', () => {
        expect(todoRows(null, dashboard())).toEqual([]);
        expect(todoRows(null, dashboard(kindAlerts(0, 0, 2))).map((row) => row.kind)).toEqual(['stock']);
    });
});
