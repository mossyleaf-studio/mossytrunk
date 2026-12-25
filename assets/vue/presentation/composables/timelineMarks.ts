import type { Planning, Release } from '../../domain/planning.ts';
import { addDays, daysBetween } from '../../domain/days.ts';

const MIN_WEEKS = 6;

export interface Range {
    start: string;
    weeks: number;
    days: number;
}

export interface Mark {
    shape: 'segment' | 'diamond' | 'flag' | 'bar';
    tone: string;
    text?: string;
    waiting?: boolean;
    commission?: boolean;
    parts: string[];
}

export interface TimelineItem extends Mark {
    from: number;
    span: number;
    label: string;
}

const mondayOf = (day: string) => addDays(day, -((new Date(day).getUTCDay() + 6) % 7));
const latest = (days: string[]) => days.reduce((last, day) => (day > last ? day : last));

export function rangeOf(planning: Planning, releases: Release[]): Range {
    const start = addDays(mondayOf(planning.today), -7);
    const last = latest([
        planning.today,
        ...planning.events.map((event) => event.end),
        ...releases.map((release) => release.day),
        ...planning.commissions.map((commission) => commission.end),
        ...planning.restocks.flatMap((restock) => [restock.orderBy, restock.readyBy, restock.day]),
    ]);
    const weeks = Math.max(MIN_WEEKS, daysBetween(start, mondayOf(last)) / 7 + 1);

    return { start, weeks, days: weeks * 7 };
}

export function place(range: Range, from: string, to: string, item: Mark): TimelineItem[] {
    const first = Math.max(0, daysBetween(range.start, from));
    const end = item.tone === 'late' ? Math.max(0, daysBetween(range.start, to)) : daysBetween(range.start, to);
    if (end < 0) return [];
    const parts = item.parts.filter(Boolean);

    return [{ ...item, parts, from: first, span: end - first + 1, label: parts.join(' · ') }];
}
