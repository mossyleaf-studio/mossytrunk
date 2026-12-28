import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import type { Planning, RestockItem } from '../domain/planning.ts';
import { resetToastsForTests, useToast } from './useToast.ts';

const api = { put: vi.fn() };
vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => api }));
vi.mock('../i18n/index.ts', () => ({ t: (key: string) => key }));

const { useAgendaTicks } = await import('./useAgendaTicks.ts');
const toasts = useToast().toasts as Array<{ type: string; message: string }>;

const restock = (id: string, ordered = false): RestockItem => ({
    kind: 'restock', id, state: 'upcoming', supplier: { id: 's', name: 'Supplier' }, note: null, day: '2026-05-10', event: { id: 'e', name: 'Event', start: '2026-05-10', end: '2026-05-10', status: 'confirmed', approximate: false }, readyBy: '2026-05-08',
    leadDays: 2, orderBy: '2026-04-29', ordered, orderedOn: null, supplierOrder: null, past: false,
});
const [first, second] = [restock('a'), restock('b')];

const planningOf = (thisWeek: RestockItem[]): Planning => ({ today: '2026-05-01', events: [], releases: [], restocks: [], commissions: [], overdue: [], late: [], thisWeek, later: [], waiting: [] });

function arrange(listed = [first, second]) {
    const planning = ref<Planning | null>(planningOf(listed));
    const server = { listed };
    const busy = ref(false);
    const reload = vi.fn(() => { planning.value = planningOf(server.listed); });
    const ticks = useAgendaTicks({ planning, reload, busy });
    const shown = () => ticks.agenda.value?.thisWeek.map((row) => [row.kind === 'restock' && row.id, ticks.ticks.value.get(row.kind === 'restock' ? row.id : '')]);
    return { ...ticks, busy, reload, server, shown };
}

function held() {
    const answers: { resolve: () => void; reject: (error: Error) => void }[] = [];
    api.put.mockImplementation(() => new Promise<void>((resolve, reject) => { answers.push({ resolve, reject }); }));
    return answers;
}

const flush = () => vi.advanceTimersByTimeAsync(0);

describe('useAgendaTicks', () => {
    beforeEach(() => {
        resetToastsForTests();
        vi.resetAllMocks();
        vi.useFakeTimers();
    });

    afterEach(() => vi.useRealTimers());

    it('sends the tick at once and keeps the row 650 ms although the planning dropped it', async () => {
        const { tick, server, shown } = arrange();
        server.listed = [second];
        tick(first, true);
        expect(shown()).toEqual([['a', true], ['b', undefined]]);
        await flush();
        expect(api.put).toHaveBeenCalledWith('/api/restocks/a/ordered', { ordered: true });
        await vi.advanceTimersByTimeAsync(649);
        expect(shown()).toEqual([['a', true], ['b', undefined]]);
        await vi.advanceTimersByTimeAsync(1);
        expect(shown()).toEqual([['b', undefined]]);
    });

    it('never drops a row before its save has succeeded', async () => {
        const answers = held();
        const { tick, server, shown } = arrange();
        server.listed = [second];
        tick(first, true);
        await vi.advanceTimersByTimeAsync(2000);
        expect(shown()).toEqual([['a', true], ['b', undefined]]);
        answers[0]?.resolve();
        await flush();
        expect(shown()).toEqual([['b', undefined]]);
    });

    it('saves two ticks in click order, each row held for its own time', async () => {
        const answers = held();
        const { tick, server, shown, busy, locked } = arrange();
        tick(first, true);
        await vi.advanceTimersByTimeAsync(400);
        tick(second, true);
        expect([busy.value, locked.value]).toEqual([true, false]);
        expect(api.put).toHaveBeenCalledOnce();
        server.listed = [second];
        answers[0]?.resolve();
        await flush();
        server.listed = [];
        answers[1]?.resolve();
        await vi.advanceTimersByTimeAsync(250);
        expect(api.put).toHaveBeenCalledTimes(2);
        expect(shown()).toEqual([['b', true]]);
        expect(busy.value).toBe(false);
        await vi.advanceTimersByTimeAsync(400);
        expect(shown()).toEqual([]);
    });

    it('cancels a tick unticked during its save: the row stays and the last click is saved', async () => {
        const answers = held();
        const { tick, shown } = arrange();
        tick(first, true);
        tick(first, false);
        expect(shown()?.[0]).toEqual(['a', false]);
        await flush();
        answers[0]?.resolve();
        await flush();
        answers[1]?.resolve();
        await vi.advanceTimersByTimeAsync(2000);
        expect(api.put).toHaveBeenLastCalledWith('/api/restocks/a/ordered', { ordered: false });
        expect(shown()).toEqual([['a', undefined], ['b', undefined]]);
    });

    it('unticks a row whose tick is refused, keeps it in place and shows the error', async () => {
        api.put.mockRejectedValue(new Error('Refused'));
        const { tick, shown, reload, busy } = arrange();
        tick(first, true);
        await flush();
        expect(shown()).toEqual([['a', undefined], ['b', undefined]]);
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['error', 'Refused']]);
        expect(reload).toHaveBeenCalledOnce();
        expect(busy.value).toBe(false);
    });

    it('ticks the row again when its untick is refused, then lets it leave', async () => {
        const { tick, server, shown } = arrange();
        server.listed = [second];
        tick(first, true);
        await flush();
        api.put.mockRejectedValue(new Error('Refused'));
        tick(first, false);
        await flush();
        expect(shown()?.[0]).toEqual(['a', true]);
        await vi.advanceTimersByTimeAsync(650);
        expect(shown()).toEqual([['b', undefined]]);
    });

    it('takes no tick while another action of the page is saving', () => {
        const { tick, busy, locked } = arrange();
        busy.value = true;
        tick(first, true);
        expect(locked.value).toBe(true);
        expect(api.put).not.toHaveBeenCalled();
    });
});
