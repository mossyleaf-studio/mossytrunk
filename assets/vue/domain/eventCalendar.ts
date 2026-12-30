import { byWish, closingDayOf, isCalledOff, type UnconfirmedEvent } from './eventApplication.ts';
import { addDays, daysBetween } from './days.ts';

export const PERIOD_MONTHS = 12;
export const PERIOD_STEP = 3;

export interface Period {
    month: string;
    start: string;
    end: string;
    days: number;
}

export type Reading =
    | { kind: 'closed' | 'untilEvent' | 'openUnknown' | 'unknown' | 'waiting' | 'none' }
    | { kind: 'opens' | 'sent'; day: string }
    | { kind: 'daysLeft'; days: number };

export function shiftMonth(month: string, months: number): string {
    const [year = 0, number = 1] = month.split('-').map(Number);

    return new Date(Date.UTC(year, number - 1 + months, 1)).toISOString().slice(0, 7);
}

export const monthOf = (asked: string, today: string): string => (/^20\d\d-(0[1-9]|1[0-2])$/.test(asked) ? asked : today.slice(0, 7));

export function periodOf(month: string): Period {
    const start = `${month}-01`;
    const end = addDays(`${shiftMonth(month, PERIOD_MONTHS)}-01`, -1);

    return { month, start, end, days: daysBetween(start, end) + 1 };
}

export function applicationSpan(event: UnconfirmedEvent): { from: string; to: string } | null {
    const closes = closingDayOf(event);
    const from = event.opensOn ?? closes;
    if (from === null) return null;
    const to = closes ?? from;

    return { from, to: to < from ? from : to };
}

const hasBegun = (event: UnconfirmedEvent, today: string) => (event.approximate ? event.endDate < today : event.startDate <= today);

const isClosed = (event: UnconfirmedEvent, today: string) => (event.closesOn !== null && event.closesOn < today)
    || event.endDate < today
    || (event.closing === 'until_event' && hasBegun(event, today));

function answeredReading(event: UnconfirmedEvent): Reading {
    if (event.sentOn !== null) return { kind: 'sent', day: event.sentOn };

    return { kind: event.status === 'applied' ? 'waiting' : 'none' };
}

export function readingOf(event: UnconfirmedEvent, today: string): Reading {
    if (event.status === 'applied' || isCalledOff(event.status)) return answeredReading(event);
    if (isClosed(event, today)) return { kind: 'closed' };
    if (event.opensOn !== null && event.opensOn > today) return { kind: 'opens', day: event.opensOn };
    if (event.closesOn !== null) return { kind: 'daysLeft', days: daysBetween(today, event.closesOn) };
    if (event.closing === 'until_event') return { kind: 'untilEvent' };

    return { kind: event.opensOn === null ? 'unknown' : 'openUnknown' };
}

const meets = (from: string, to: string, period: Period) => from <= period.end && to >= period.start;

export function inPeriod(event: UnconfirmedEvent, period: Period, today: string): boolean {
    const application = applicationSpan(event);

    return (event.status === 'to_apply' && event.endDate >= today)
        || meets(event.startDate, event.endDate, period)
        || (application !== null && meets(application.from, application.to, period));
}

type GroupKey = 'apply' | 'check' | 'sent' | 'confirmed';

function groupOf(event: UnconfirmedEvent, today: string): GroupKey {
    if (event.status !== 'to_apply') return event.status === 'confirmed' ? 'confirmed' : 'sent';

    return ['unknown', 'openUnknown'].includes(readingOf(event, today).kind) ? 'check' : 'apply';
}

export function calendarGroups(events: UnconfirmedEvent[], period: Period, today: string) {
    const shown = events.filter((event) => inPeriod(event, period, today));
    const wished = byWish(today);
    const orders: Record<GroupKey, (a: UnconfirmedEvent, b: UnconfirmedEvent) => number> = {
        apply: (a, b) => Number(isClosed(a, today)) - Number(isClosed(b, today)) || wished(a, b),
        check: wished,
        sent: wished,
        confirmed: (a, b) => a.startDate.localeCompare(b.startDate),
    };

    return (['apply', 'check', 'sent', 'confirmed'] as const)
        .map((key) => ({ key, events: shown.filter((event) => groupOf(event, today) === key).sort(orders[key]) }))
        .filter((group) => group.events.length > 0);
}

export function overlapsOf(event: UnconfirmedEvent, all: UnconfirmedEvent[]) {
    const others = event.status === 'confirmed'
        ? []
        : all.filter((other) => other.id !== event.id && other.startDate <= event.endDate && other.endDate >= event.startDate);

    return {
        sure: others.filter((other) => !event.approximate && !other.approximate),
        maybe: others.filter((other) => event.approximate || other.approximate),
    };
}
