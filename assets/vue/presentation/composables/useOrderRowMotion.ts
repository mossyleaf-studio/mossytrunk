import { nextTick, shallowRef, watch } from 'vue';
import type { ListChange } from '../../application/useListChange.ts';
import type { OrderSummary } from '../../domain/order.ts';
import { holdActive } from './holdFocus.ts';
import { dayKey } from './orderWording.ts';
import { reducedMotion, slideThrough, stillSliding } from './slide.ts';

export interface DayFigures { count: number; total: number; profit: number }
export interface OrderEntry { key: string; order: OrderSummary; day?: DayFigures | undefined }
export interface ShownEntry extends OrderEntry { entering?: boolean; leaving?: boolean }

const animationsDone = (animations: Animation[]) => Promise.allSettled(animations.map((animation) => animation.finished));

interface Options {
    entries: () => OrderEntry[];
    change: () => ListChange | null;
    root: () => HTMLElement | null;
    settled: () => void;
}

export function useOrderRowMotion({ entries, change, root, settled }: Options) {
    const shown = shallowRef<ShownEntry[]>(entries());
    let generation = 0;

    const rows = () => root()?.querySelectorAll<HTMLElement>('tbody tr') ?? [];
    const scroller = () => root()?.querySelector<HTMLElement>('.data-table__scroll');

    async function showAtOnce(next: ShownEntry[]) {
        const restore = root()?.contains(document.activeElement) ? holdActive() : null;
        stillSliding(rows());
        scroller()?.style.removeProperty('min-height');
        shown.value = next;
        settled();
        await nextTick();
        restore?.();
    }

    async function add(next: OrderEntry[], added: string) {
        const known = new Set(shown.value.map((entry) => entry.key));
        if (known.has(added) || !next.some((entry) => entry.key === added)) return showAtOnce(next);
        await slideThrough(root(), () => { shown.value = next.map((entry) => ({ ...entry, entering: !known.has(entry.key) })); }, rows);
    }

    async function closeGaps(next: OrderEntry[], token: number) {
        if (!shown.value.some((entry) => !entry.leaving && !entry.day)) return showAtOnce(next);
        const leaving = [...root()?.querySelectorAll<HTMLElement>('tbody tr[inert]') ?? []];
        const gap = leaving.reduce((height, row) => height + row.getBoundingClientRect().height, 0);
        const box = scroller();
        if (box) box.style.minHeight = `${box.offsetHeight}px`;
        await slideThrough(root(), () => { shown.value = next; }, rows, gap);
        settled();
        const slides = root()?.getAnimations?.({ subtree: true }).filter((animation) => animation instanceof CSSTransition && animation.transitionProperty === 'translate') ?? [];
        await animationsDone(slides);
        if (token !== generation) return;
        await slideThrough(root(), () => box?.style.removeProperty('min-height'), () => root()?.querySelectorAll<HTMLElement>('.table-pagination') ?? []);
    }

    async function remove(next: OrderEntry[], removed: Set<string>, token: number) {
        const previous = shown.value;
        const kept = new Map(next.map((entry) => [entry.key, entry]));
        const rowsOfDay = (header: OrderEntry) => previous.filter((entry) => !entry.day && dayKey(entry.order) === dayKey(header.order));
        const gone = (entry: ShownEntry) => entry.leaving || (!kept.has(entry.key) && (entry.day ? rowsOfDay(entry) : [entry]).every(({ order }) => removed.has(order.id)));
        if (!previous.some(gone)) return showAtOnce(next);
        const restore = root()?.contains(document.activeElement) ? holdActive() : null;
        shown.value = previous.flatMap((entry) => (gone(entry) ? [{ ...entry, leaving: true }] : kept.get(entry.key) ?? []));
        await nextTick();
        restore?.();
        await animationsDone([...root()?.querySelectorAll('tbody tr[inert]') ?? []].flatMap((row) => row.getAnimations?.() ?? []));
        if (token === generation) await closeGaps(next, token);
    }

    watch(entries, async (next) => {
        const token = ++generation;
        const { added, removed } = change() ?? {};
        if (!shown.value.length || reducedMotion()) return showAtOnce(next);
        if (added) return add(next, added);
        if (removed) return remove(next, new Set(removed), token);
        showAtOnce(next);
    });

    return shown;
}
