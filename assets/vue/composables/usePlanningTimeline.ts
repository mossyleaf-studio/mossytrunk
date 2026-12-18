import { t } from '../i18n/index.js';
import type { Planning, PlanningEvent, Release, Restock } from '../types/planning.ts';
import { formatDate, formatDateSpan, formatDayMonth } from './useDate.ts';
import { ownerUrl } from './usePlanning.ts';
import { addDays, daysBetween } from './useRelativeDay.ts';

const MIN_WEEKS = 6;
const RESTOCK_TONES: Record<string, string> = { late: 'late', upcoming: 'upcoming', done: 'done' };

interface Range {
    start: string;
    weeks: number;
    days: number;
}

interface Mark {
    shape: 'segment' | 'diamond' | 'flag' | 'bar';
    tone: string;
    text?: string;
    waiting?: boolean;
    parts: string[];
}

export interface TimelineItem extends Mark {
    from: number;
    span: number;
    label: string;
}

export interface TimelineRow {
    key: string;
    head?: boolean;
    label: string;
    href?: string;
    meta?: string | null;
    items: TimelineItem[];
}

export interface TimelineLane {
    key: string;
    name: string;
    day: string;
    rows: TimelineRow[];
}

const mondayOf = (day: string) => addDays(day, -((new Date(day).getUTCDay() + 6) % 7));
const latest = (days: string[]) => days.reduce((last, day) => (day > last ? day : last));

function rangeOf(planning: Planning, releases: Release[]): Range {
    const start = addDays(mondayOf(planning.today), -7);
    const last = latest([
        planning.today,
        ...planning.events.map((event) => event.end),
        ...releases.map((release) => release.day),
        ...planning.restocks.flatMap((restock) => [restock.orderBy, restock.readyBy, restock.day]),
    ]);
    const weeks = Math.max(MIN_WEEKS, daysBetween(start, mondayOf(last)) / 7 + 1);

    return { start, weeks, days: weeks * 7 };
}

function place(range: Range, from: string, to: string, item: Mark): TimelineItem[] {
    const first = Math.max(0, daysBetween(range.start, from));
    const end = item.tone === 'late' ? Math.max(0, daysBetween(range.start, to)) : daysBetween(range.start, to);
    if (end < 0) return [];
    const parts = item.parts.filter(Boolean);

    return [{ ...item, parts, from: first, span: end - first + 1, label: parts.join(' · ') }];
}

const stepItems = (range: Range, release: Release) => release.steps.flatMap((step) => place(range, step.start, step.end, {
    shape: 'segment',
    tone: step.state,
    waiting: step.waiting && step.state !== 'done',
    text: step.label,
    parts: [step.label, release.owner.name, formatDateSpan(step.start, step.end), t(`planning.states.${step.state}`)],
}));

const restockLabel = (restock: Restock) => restock.note || restock.supplier.name;
const restockMeta = (restock: Restock) => (restock.note ? restock.supplier.name : null);

const restockItem = (range: Range, restock: Restock) => place(range, restock.orderBy, restock.orderBy, {
    shape: 'diamond',
    tone: RESTOCK_TONES[restock.state],
    text: restock.ordered ? t('planning.restock.mark.ordered') : t('planning.restock.mark.toOrder', { day: formatDayMonth(restock.orderBy) }),
    parts: [t('planning.restock.item.title', { supplier: restock.supplier.name }), formatDate(restock.orderBy), t(`planning.restock.states.${restock.state}`, { day: formatDate(restock.orderedOn) })],
});

const releaseRow = (range: Range, release: Release, head = false): TimelineRow => ({
    key: release.id,
    head,
    label: release.owner.name,
    href: ownerUrl(release.owner),
    meta: head ? t('planning.timeline.releaseOn', { day: formatDate(release.day) }) : null,
    items: stepItems(range, release),
});

function eventLane(range: Range, event: PlanningEvent, releases: Release[], restocks: Restock[]): TimelineLane {
    const rows: TimelineRow[] = [{
        key: event.id,
        head: true,
        label: event.name,
        href: `/events/${event.id}`,
        meta: formatDateSpan(event.start, event.end),
        items: [
            ...place(range, event.readyBy, event.readyBy, { shape: 'flag', tone: 'ready', text: t('planning.readiness.ready'), parts: [t('planning.preparation.readyBy', { day: formatDate(event.readyBy) })] }),
            ...place(range, event.start, event.end, { shape: 'bar', tone: 'event', parts: [event.name, formatDateSpan(event.start, event.end)] }),
        ],
    }, ...releases.map((release) => releaseRow(range, release))];
    rows.push(...restocks.map((restock) => ({ key: restock.id, label: restockLabel(restock), meta: restockMeta(restock), items: restockItem(range, restock) })));

    return { key: event.id, name: event.name, day: event.start, rows };
}

const legacyRestockLane = (range: Range, restock: Restock): TimelineLane => {
    const target = t('planning.restock.item.target', { day: formatDate(restock.day) });
    const meta = [restockMeta(restock), target].filter(Boolean).join(' · ');

    return {
        key: restock.id,
        name: t('planning.restock.item.title', { supplier: restock.supplier.name }),
        day: restock.day,
        rows: [{ key: restock.id, head: true, label: restockLabel(restock), meta, items: restockItem(range, restock) }],
    };
};

export function timelineOf(planning: Planning) {
    const releases = planning.releases.filter((release) => !release.past);
    const range = rangeOf(planning, releases);
    const events = new Set<string | undefined>(planning.events.map((event) => event.id));
    const onEvent = (item: { event: { id: string } | null }, event: PlanningEvent) => item.event?.id === event.id;
    const lanes: TimelineLane[] = [
        ...planning.events.map((event) => eventLane(range, event, releases.filter((release) => onEvent(release, event)), planning.restocks.filter((restock) => onEvent(restock, event)))),
        ...releases.filter((release) => !events.has(release.event?.id)).map((release) => ({ key: release.id, name: release.owner.name, day: release.day, rows: [releaseRow(range, release, true)] })),
        ...planning.restocks.filter((restock) => !events.has(restock.event?.id)).map((restock) => legacyRestockLane(range, restock)),
    ].sort((a, b) => a.day.localeCompare(b.day));

    return {
        lanes,
        days: range.days,
        today: daysBetween(range.start, planning.today),
        from: formatDate(range.start),
        to: formatDate(addDays(range.start, range.days - 1)),
        weeks: Array.from({ length: range.weeks }, (_, index) => {
            const monday = addDays(range.start, index * 7);
            return { key: monday, label: formatDayMonth(monday) };
        }),
    };
}
