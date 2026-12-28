import { t } from '../../i18n/index.ts';
import type { CommissionItem, Planning, PlanningEvent, Release, Restock } from '../../domain/planning.ts';
import { place, rangeOf, type Range, type TimelineItem } from './timelineMarks.ts';
import { formatDate, formatDateSpan, formatDayMonth } from '../../i18n/useDate.ts';
import { estimateText, eventDates, eventMark } from '../components/events/eventTexts.ts';
import { ownerUrl } from './planningLinks.ts';
import { addDays, daysBetween } from '../../domain/days.ts';

export type { TimelineItem };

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
    tone: restock.state,
    text: restock.ordered ? t('planning.restock.mark.ordered') : t('planning.restock.mark.toOrder', { day: formatDayMonth(restock.orderBy) }),
    parts: [t('planning.restock.item.title', { supplier: restock.supplier.name }), formatDate(restock.orderBy), t(`planning.restock.states.${restock.state}`, { day: formatDate(restock.orderedOn) })],
});

const releaseRow = (range: Range, release: Release, head = false): TimelineRow => ({
    key: release.id,
    head,
    label: release.owner.name,
    href: ownerUrl(release.owner),
    meta: [head ? t('planning.timeline.releaseOn', { day: formatDate(release.day) }) : null, release.tight ? t('planning.timeline.tight') : null].filter(Boolean).join(' · ') || null,
    items: stepItems(range, release),
});

function eventLane(range: Range, event: PlanningEvent, releases: Release[], restocks: Restock[]): TimelineLane {
    const mark = eventMark(event.status)?.text;
    const estimate = estimateText(event.approximate);
    const dates = eventDates({ startDate: event.start, endDate: event.end, approximate: event.approximate });
    const rows: TimelineRow[] = [{
        key: event.id,
        head: true,
        label: event.name,
        href: `/events/${event.id}`,
        meta: [dates, mark, estimate].filter(Boolean).join(' · '),
        items: [
            ...place(range, event.readyBy, event.readyBy, { shape: 'flag', tone: 'ready', text: t('planning.readiness.ready'), parts: [t('planning.preparation.readyBy', { day: formatDate(event.readyBy) }), estimate ?? ''] }),
            ...place(range, event.start, event.end, { shape: 'bar', tone: 'event', parts: [event.name, dates, mark ?? ''] }),
        ],
    }, ...releases.map((release) => releaseRow(range, release))];
    rows.push(...restocks.map((restock) => ({ key: restock.id, label: restockLabel(restock), meta: restockMeta(restock), items: restockItem(range, restock) })));

    return { key: event.id, name: [event.name, mark].filter(Boolean).join(' · '), day: event.start, rows };
}

const commissionLane = (range: Range, commission: CommissionItem): TimelineLane => {
    const meta = `${t('planning.commission.tag')} · ${commission.customer}`;
    const items = place(range, commission.start, commission.end, {
        shape: 'segment',
        tone: commission.state,
        commission: true,
        text: t('planning.commission.tag'),
        parts: [commission.title, meta, formatDateSpan(commission.start, commission.end), t(`planning.states.${commission.state}`), commission.afterDelivery ? t('planning.commission.afterDelivery') : ''],
    });

    return {
        key: commission.id,
        name: commission.title,
        day: commission.start,
        rows: [{ key: commission.id, head: true, label: commission.title, href: `/commissions/${commission.id}`, meta, items }],
    };
};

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
        ...planning.restocks.filter((restock) => !events.has(restock.event.id)).map((restock) => legacyRestockLane(range, restock)),
        ...planning.commissions.filter((commission) => !commission.done || commission.end >= planning.today).map((commission) => commissionLane(range, commission)),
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
