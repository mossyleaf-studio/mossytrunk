import { shallowRef, watch, type Ref } from 'vue';
import { AGENDA_GROUPS, agendaLists, itemKey, keptRow, withKept, type AgendaEntry, type AgendaLists } from '../../domain/agenda.ts';
import type { AgendaGroup } from '../../domain/planning.ts';
import { holdActive } from './holdFocus.ts';
import { slideThrough } from './slide.ts';

export interface ShownRow { entry: AgendaEntry; motion: 'entering' | 'leaving' | null }

const ACTIVE = { entering: 'agenda-row-enter-active', leaving: 'agenda-row-leave-active' };

function nextRows(shown: ShownRow[], listed: AgendaEntry[], loaded: boolean): ShownRow[] {
    const previous = shown.map((row) => row.entry);
    const before = new Map(shown.map((row) => [itemKey(row.entry), row]));
    const known = new Set(listed.map(itemKey));
    const gone = previous.filter((entry) => !known.has(itemKey(entry))).flatMap((entry) => keptRow(previous, itemKey(entry)) ?? []);
    return withKept(listed, gone).map((entry): ShownRow => {
        const row = before.get(itemKey(entry));
        if (!known.has(itemKey(entry))) return { entry, motion: 'leaving' };
        if (!row) return { entry, motion: loaded ? 'entering' : null };
        return { entry, motion: row.motion === 'entering' ? 'entering' : null };
    });
}

export function useRowMotion(lists: () => AgendaLists | null, scope: Ref<HTMLElement | null>) {
    const shown = shallowRef(agendaLists((): ShownRow[] => []));
    let loaded = false;

    function neighbourBox(row: Element) {
        const rows = [...(scope.value?.querySelectorAll('.agenda-row') ?? [])];
        const at = rows.indexOf(row);
        const near = [...rows.slice(at + 1), ...rows.slice(0, at).reverse()].find((other) => !other.matches('[inert]'));
        return near?.querySelector<HTMLElement>('[role="checkbox"]');
    }

    async function show(change: () => Record<AgendaGroup, ShownRow[]>) {
        const focused = document.activeElement?.closest('.agenda-block') ? document.activeElement : null;
        const restore = focused ? holdActive() : null;
        await slideThrough(scope.value, () => { shown.value = change(); });
        const leaving = focused?.closest('.agenda-row[inert]');
        const box = leaving && neighbourBox(leaving);
        if (box) box.focus();
        else restore?.();
    }

    async function finish(group: AgendaGroup, key: string, motion: 'entering' | 'leaving') {
        const element = [...(scope.value?.querySelectorAll<HTMLElement>(`.${ACTIVE[motion]}`) ?? [])].find((row) => row.dataset['key'] === key);
        await Promise.allSettled(element?.getAnimations().filter((animation) => animation instanceof CSSAnimation).map((animation) => animation.finished) ?? []);
        const settled = (row: ShownRow) => {
            if (row.motion !== motion || itemKey(row.entry) !== key) return [row];
            return motion === 'leaving' ? [] : [{ ...row, motion: null }];
        };
        await show(() => ({ ...shown.value, [group]: shown.value[group].flatMap(settled) }));
    }

    watch(lists, async (next) => {
        if (!next) return;
        const previous = shown.value;
        const rows = agendaLists((group) => nextRows(previous[group], next[group], loaded));
        loaded = true;
        await show(() => rows);
        for (const group of AGENDA_GROUPS) {
            const moving = new Set(previous[group].map((row) => `${row.motion} ${itemKey(row.entry)}`));
            for (const { entry, motion } of rows[group]) {
                if (motion && !moving.has(`${motion} ${itemKey(entry)}`)) void finish(group, itemKey(entry), motion);
            }
        }
    }, { immediate: true });

    return shown;
}
