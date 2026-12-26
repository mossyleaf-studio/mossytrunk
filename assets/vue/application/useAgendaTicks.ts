import { computed, ref, shallowReactive, type Ref } from 'vue';
import { AGENDA_GROUPS, heldAgenda, isTicked, itemKey, keptRow, withTicked, type AgendaEntry, type HeldRow } from '../domain/agenda.ts';
import type { AgendaItem, Planning } from '../domain/planning.ts';
import { tickCommissionWork, tickReleaseStep, tickRestock } from '../infrastructure/api/planning.ts';
import { reloadAfterWrite } from './reloadAfterWrite.ts';
import { useToast } from './useToast.ts';

const HOLD_MS = 650;

interface Held extends HeldRow {
    saved: boolean;
    writes: number;
    holding: boolean;
    timer?: ReturnType<typeof setTimeout> | undefined;
}

function write(item: AgendaItem, done: boolean) {
    if (item.kind === 'commission') return tickCommissionWork(item.id, done);
    return item.kind === 'restock' ? tickRestock(item.id, done) : tickReleaseStep(item.release.id, item.label, done);
}

export function useAgendaTicks({ planning, reload, busy }: { planning: Ref<Planning | null>; reload: () => unknown; busy: Ref<boolean> }) {
    const toast = useToast();
    const held = shallowReactive(new Map<string, Held>());
    const pending = ref(0);
    let queue: Promise<void> = Promise.resolve();
    const agenda = computed(() => (planning.value ? heldAgenda(planning.value, [...held.values()]) : null));
    const ticks = computed(() => new Map([...held].map(([key, row]) => [key, isTicked(row.entry)])));
    const locked = computed(() => busy.value && pending.value === 0);

    function change(key: string, changes: Partial<Held>) {
        const row = held.get(key);
        if (row) held.set(key, { ...row, ...changes });
    }

    function release(key: string) {
        const row = held.get(key);
        if (row && !row.writes && !row.holding) held.delete(key);
    }

    function hold(key: string, ticked: boolean) {
        const row = held.get(key);
        if (!row) return;
        clearTimeout(row.timer);
        const elapsed = () => {
            change(key, { holding: false });
            release(key);
        };
        change(key, { entry: withTicked(row.entry, ticked), holding: ticked, timer: ticked ? setTimeout(elapsed, HOLD_MS) : undefined });
    }

    function listedRow(key: string): Held | undefined {
        for (const group of AGENDA_GROUPS) {
            const row = agenda.value && keptRow(agenda.value[group], key);
            if (row) return { ...row, group, saved: isTicked(row.entry), writes: 0, holding: false };
        }
        return undefined;
    }

    async function save(entry: AgendaEntry, done: boolean) {
        const key = itemKey(entry);
        const saved = await toast.attempt(() => write(entry, done));
        const row = held.get(key);
        if (saved) change(key, { saved: done });
        else if (row?.writes === 1) hold(key, row.saved);
        await (saved ? reloadAfterWrite(reload, toast) : Promise.resolve(reload()).catch(() => undefined));
        change(key, { writes: (held.get(key)?.writes ?? 1) - 1 });
        release(key);
        pending.value -= 1;
        busy.value = pending.value > 0;
    }

    function tick(entry: AgendaEntry, done: boolean) {
        const key = itemKey(entry);
        const row = held.get(key) ?? listedRow(key);
        if (locked.value || !row) return;
        held.set(key, { ...row, writes: row.writes + 1 });
        hold(key, done);
        pending.value += 1;
        busy.value = true;
        queue = queue.then(() => save(entry, done));
    }

    return { agenda, ticks, locked, tick };
}
