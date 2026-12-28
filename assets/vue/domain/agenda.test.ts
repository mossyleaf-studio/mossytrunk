import { describe, expect, it } from 'vitest';
import { agendaOf, dueOf, heldAgenda, isTicked, itemKey, keptRow, pending, withKept } from './agenda.ts';
import type { AgendaItem, Planning, Release, RestockItem, StepItem, StepState } from './planning.ts';

const step = (state: StepState = 'ongoing', releaseId = 'r'): StepItem => ({
    kind: 'step', state, label: 'Encrage', days: 1, perDesign: false, waiting: false, duration: 1, done: state === 'done', start: '2026-05-01', end: '2026-05-02',
    release: { id: releaseId, day: '2026-05-10' }, owner: { kind: 'design', id: 'd', name: 'Design' },
});
const restock: RestockItem = {
    kind: 'restock', id: 'x', state: 'upcoming', supplier: { id: 's', name: 'Supplier' }, note: null, day: '2026-05-10', event: { id: 'e', name: 'Event', start: '2026-05-10', end: '2026-05-10', status: 'confirmed', approximate: false }, readyBy: '2026-05-08',
    leadDays: 2, orderBy: '2026-04-29', ordered: false, orderedOn: null, supplierOrder: null, past: false,
};
const release: Release = { id: 'r', owner: { kind: 'design', id: 'd', name: 'Design' }, day: '2026-05-10', event: { id: 'e', name: 'Event', start: '2026-05-10', end: '2026-05-10', status: 'confirmed', approximate: false }, past: false, tight: false, steps: [] };
const planning = (late: AgendaItem[]): Planning => ({ today: '2026-05-01', events: [], releases: [release], restocks: [], commissions: [], overdue: [], late, thisWeek: [], later: [], waiting: [] });

describe('agendaOf', () => {
    it('gives each step of a group the event of its release, and leaves the other items as they are', () => {
        expect(agendaOf(planning([step(), step('ongoing', 'unknown'), restock]), 'late')).toEqual([
            { ...step(), event: { id: 'e', name: 'Event', start: '2026-05-10', end: '2026-05-10', status: 'confirmed', approximate: false } },
            { ...step('ongoing', 'unknown'), event: null },
            restock,
        ]);
    });
});

describe('dueOf', () => {
    it('is the order day of a restock, the start of what is upcoming and the end of the rest', () => {
        expect([dueOf(restock), dueOf(step('upcoming')), dueOf(step('ongoing'))]).toEqual(['2026-04-29', '2026-05-01', '2026-05-02']);
    });
});

describe('pending', () => {
    it('keeps what is left to do', () => {
        expect(pending([step('done'), step('late'), restock])).toEqual([step('late'), restock]);
    });
});

describe('itemKey', () => {
    it('tells two steps apart by release and label, the other items by id', () => {
        expect([itemKey(step()), itemKey(restock)]).toEqual(['r-Encrage', 'x']);
    });
});

describe('isTicked', () => {
    it('reads the order of a restock and the work of the rest', () => {
        expect([isTicked({ ...restock, ordered: true }), isTicked(step('done')), isTicked(step()), isTicked(restock)]).toEqual([true, true, false, false]);
    });
});

describe('keptRow and withKept', () => {
    const [a, b, c] = ['a', 'b', 'c'].map((id) => ({ ...restock, id })) as [RestockItem, RestockItem, RestockItem];
    const keys = (rows: ReturnType<typeof withKept>) => rows.map(itemKey);

    it('puts back the rows that are no longer listed at their place, whatever the order of the ticks', () => {
        const kept = [keptRow([a, b, c], 'a'), keptRow([a, b, c], 'b')].flatMap((row) => row ?? []);
        expect(keys(withKept([c], kept))).toEqual(['a', 'b', 'c']);
        expect(keys(withKept([c], [...kept].reverse()))).toEqual(['a', 'b', 'c']);
        expect(keys(withKept([a, c], [keptRow([a, b, c], 'b')].flatMap((row) => row ?? [])))).toEqual(['a', 'b', 'c']);
    });

    it('has nothing to keep of an unknown row', () => {
        expect(keptRow([a], 'z')).toBeUndefined();
    });
});

describe('heldAgenda', () => {
    it('adds a held row to its block only while the planning no longer lists it', () => {
        const held = [{ group: 'late' as const, entry: restock, before: [] }];
        expect(heldAgenda(planning([]), held).late).toEqual([restock]);
        expect(heldAgenda(planning([restock]), held).late).toEqual([restock]);
        expect(heldAgenda({ ...planning([]), later: [restock] }, held)).toMatchObject({ late: [], later: [restock] });
    });
});
