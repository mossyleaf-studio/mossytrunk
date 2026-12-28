import { t } from '../../../i18n/index.ts';
import { formatDate } from '../../../i18n/useDate.ts';
import { eventDates } from './eventTexts.ts';
import { applicationSpan, closingDayOf, overlapsOf, readingOf, type Period, type Reading } from '../../../domain/eventCalendar.ts';
import { daysBetween } from '../../../domain/days.ts';
import type { UnconfirmedEvent } from '../../../domain/eventApplication.ts';

export interface CalendarMark {
    kind: 'application' | 'opening' | 'closing' | 'days' | 'approximate';
    from: number;
    span: number;
    shown: boolean;
    label: string;
}

function mark(period: Period, kind: CalendarMark['kind'], from: string, to: string, label: string): CalendarMark {
    const first = daysBetween(period.start, from);
    const span = daysBetween(from, to) + 1;

    return { kind, from: first, span, shown: first < period.days && first + span > 0, label };
}

function applicationLabel(event: UnconfirmedEvent) {
    const opening = event.opensOn ? t('events.calendar.opening', { day: formatDate(event.opensOn) }) : t('events.calendar.openingUnknown');
    let closing = t('events.calendar.closingUnknown');
    if (event.closing === 'until_event') closing = t('events.calendar.untilEvent');
    else if (event.closesOn) closing = t('events.calendar.closing', { day: formatDate(event.closesOn) });

    return t('events.calendar.applicationMark', { name: event.name, opening, closing });
}

function applicationKind(event: UnconfirmedEvent): CalendarMark['kind'] {
    if (event.opensOn === null) return 'closing';

    return closingDayOf(event) === null ? 'opening' : 'application';
}

function marksOf(event: UnconfirmedEvent, period: Period): CalendarMark[] {
    const application = applicationSpan(event);
    const days = mark(period, event.approximate ? 'approximate' : 'days', event.startDate, event.endDate, t('events.calendar.eventMark', { name: event.name, dates: eventDates(event) }));

    return application === null
        ? [days]
        : [mark(period, applicationKind(event), application.from, application.to, applicationLabel(event)), days];
}

function readingText(reading: Reading): string {
    if (reading.kind === 'opens') return t('events.calendar.reading.opens', { day: formatDate(reading.day) });
    if (reading.kind !== 'daysLeft') return t(`events.calendar.reading.${reading.kind}`);

    return reading.days === 0 ? t('events.calendar.reading.lastDay') : t('events.calendar.reading.daysLeft', { n: reading.days }, reading.days);
}

function overlapTexts(event: UnconfirmedEvent, all: UnconfirmedEvent[]): string[] {
    const { sure, maybe } = overlapsOf(event, all);
    const names = (events: UnconfirmedEvent[]) => events.map((other) => other.name).join(', ');

    return [
        sure.length ? t('events.calendar.overlap', { names: names(sure) }) : null,
        maybe.length ? t('events.calendar.maybeOverlap', { names: names(maybe) }) : null,
    ].filter((text) => text !== null);
}

function unknownEndOf(event: UnconfirmedEvent): string | null {
    if (applicationSpan(event) === null) return null;
    const kind = applicationKind(event);
    if (kind === 'opening') return t('events.calendar.unknownClosing');

    return kind === 'closing' ? t('events.calendar.unknownOpening') : null;
}

export const rowOf = (event: UnconfirmedEvent, all: UnconfirmedEvent[], period: Period, today: string) => ({
    id: event.id,
    name: event.name,
    dates: eventDates(event),
    reading: event.status === 'to_apply' ? readingText(readingOf(event, today)) : t(`events.status.${event.status}`),
    unknownEnd: unknownEndOf(event),
    overlaps: overlapTexts(event, all),
    marks: marksOf(event, period),
});
