import { describe, expect, it, vi } from 'vitest';
import type { CommissionItem, Planning, Restock } from '../../domain/planning.ts';
import { present } from '../../domain/present.ts';

vi.mock('../../i18n/locale.ts', () => ({ perLocale: (make: (locale: string) => unknown) => () => make('en') }));
vi.mock('../../i18n/index.ts', () => ({ t: (key: string, params?: Record<string, string>) => [key, ...Object.values(params ?? {})].join(' ') }));

const { timelineOf } = await import('./usePlanningTimeline.ts');

const restock = (id: string, note: string | null, ordered = false): Restock => ({
    id, note, ordered, supplier: { id: 's', name: 'Imprimerie' }, day: '2026-12-30', event: { id: 'e', name: 'Marché', start: '2026-05-10', end: '2026-05-10', status: 'confirmed', approximate: false }, readyBy: '2026-12-27',
    leadDays: 3, orderBy: '2026-12-24', orderedOn: ordered ? '2026-12-20' : null, supplierOrder: null, state: ordered ? 'done' : 'upcoming', past: false,
});
const planning = (restocks: Restock[]): Planning => ({
    today: '2026-12-18', late: [], thisWeek: [], later: [], waiting: [], releases: [], restocks, commissions: [], overdue: [],
    events: [{ id: 'e', name: 'Marché', start: '2026-12-30', end: '2026-12-31', readyBy: '2026-12-27', readyDaysBefore: 3, status: 'confirmed', approximate: false }],
});
const restockRows = (restocks: Restock[]) => present(timelineOf(planning(restocks)).lanes[0]).rows.slice(1);

describe('timelineOf restock rows', () => {
    it('leads with the note and puts the supplier in muted text', () => {
        const rows = restockRows([restock('a', 'stickers holo'), restock('b', 'cartes postales')]);
        expect(rows.map((row) => [row.label, row.meta])).toEqual([['stickers holo', 'Imprimerie'], ['cartes postales', 'Imprimerie']]);
    });

    it('shows the supplier alone without a note', () => {
        expect(restockRows([restock('a', null)]).map((row) => [row.label, row.meta])).toEqual([['Imprimerie', null]]);
    });

    it('writes the state beside the diamond', () => {
        const [toOrder, ordered] = restockRows([restock('a', null), restock('b', null, true)]).map((row) => present(row.items[0]));
        expect(toOrder?.text).toBe('planning.restock.mark.toOrder Dec 24');
        expect(ordered?.text).toBe('planning.restock.mark.ordered');
    });

    it('keeps the supplier in the tooltip and accessible label', () => {
        const item = present(restockRows([restock('a', 'stickers holo')])[0]?.items[0]);
        expect(item.label).toContain('planning.restock.item.title Imprimerie');
    });
});

describe('timelineOf event lanes', () => {
    it('marks an unconfirmed event and calls its approximate dates an estimate', () => {
        const [event] = planning([]).events;
        const lane = present(timelineOf({ ...planning([]), events: [{ ...present(event), status: 'applied', approximate: true }] }).lanes[0]);
        expect(lane.name).toBe('Marché · planning.mark.unconfirmed');
        expect(lane.rows[0]?.meta).toContain('planning.mark.unconfirmed · planning.mark.estimate');
        expect(lane.rows[0]?.items.map((item) => item.label).join(' ')).toContain('planning.mark.estimate');
    });
});

describe('timelineOf commission lanes', () => {
    const commission = (id: string, done: boolean, end: string): CommissionItem => ({
        kind: 'commission', id, title: `Portrait ${id}`, customer: 'Camille', plannedDays: 2, start: '2026-12-15', end, deliveryDay: null, afterDelivery: false, done, state: done ? 'done' : 'ongoing',
    });

    it('gives each commission a lane named apart from the designs, and leaves out past finished ones', () => {
        const lanes = timelineOf({ ...planning([]), events: [], commissions: [commission('a', false, '2026-12-19'), commission('b', true, '2026-12-16')] }).lanes;
        expect(lanes.map((lane) => [lane.name, lane.rows[0]?.href, lane.rows[0]?.meta, lane.rows[0]?.items[0]?.commission])).toEqual([['Portrait a', '/commissions/a', 'planning.commission.tag · Camille', true]]);
    });
});
