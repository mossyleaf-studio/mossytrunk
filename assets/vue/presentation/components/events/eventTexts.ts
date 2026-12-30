import { Check, Send, X } from '@lucide/vue';
import { t } from '../../../i18n/index.ts';
import { formatDate, formatDateSpan, formatLongMonth, formatNearDay, fromToday } from '../../../i18n/useDate.ts';
import { intlLocale } from '../../../i18n/locale.ts';
import { readingOf, type Reading } from '../../../domain/eventCalendar.ts';
import { toneOf } from '../../../domain/calendarMarks.ts';
import { isCalledOff, type EventApplication, type EventStatus, type UnconfirmedEvent } from '../../../domain/eventApplication.ts';

export const eventDates = (event: { startDate: string; endDate: string; approximate?: boolean }) => (event.approximate
    ? t('events.dates.approximate', { month: formatLongMonth(event.startDate) })
    : formatDateSpan(event.startDate, event.endDate));

const wholeNumber = (value: number) => new Intl.NumberFormat(intlLocale()).format(value);

export const priorityText = (priority: number) => t('events.facts.priority', { value: wholeNumber(priority) });

export const attendanceText = (attendance: number) => t('events.facts.attendance', { value: wholeNumber(attendance) });

export const applicationTexts = (event: Omit<EventApplication, 'applicationLink'>) => [
    event.opensOn ? t('events.application.opensOn', { day: formatDate(event.opensOn) }) : null,
    event.closing === 'day' ? t('events.application.closesOn', { day: formatDate(event.closesOn) }) : t(`events.application.${event.closing}`),
].filter((text) => text !== null);

export const STATUS_TONES: Record<EventStatus, 'neutral' | 'warning' | 'danger' | 'success'> = {
    to_apply: 'warning',
    applied: 'neutral',
    confirmed: 'success',
    refused: 'danger',
    dropped: 'neutral',
};

export const STATUS_ICONS = { to_apply: false, applied: Send, confirmed: Check, refused: X, dropped: X } as const;

export function shortReading(reading: Reading, today: string): string {
    if (reading.kind === 'opens' || reading.kind === 'sent') return t(`events.reading.${reading.kind}`, { day: formatNearDay(reading.day, today) });
    if (reading.kind === 'none') return '—';
    if (reading.kind !== 'daysLeft') return t(`events.reading.${reading.kind}`);
    if (reading.days > 1) return t('events.reading.daysLeft', { n: reading.days });

    return t(reading.days === 0 ? 'events.reading.lastDay' : 'events.reading.tomorrow');
}

export function closingNoteOf(event: UnconfirmedEvent, today: string): { text: string; tone: 'muted' | 'danger' } | null {
    if (event.status !== 'to_apply') return null;
    const reading = readingOf(event, today);
    if (reading.kind === 'closed') return { text: shortReading(reading, today), tone: 'muted' };
    const { closesOn } = event;
    if (closesOn === null || closesOn < today) return null;

    return { text: fromToday(closesOn, new Date(`${today}T12:00:00Z`)), tone: toneOf({ ...event, opensOn: null }, today) === 'danger' ? 'danger' : 'muted' };
}

export function eventMark(status: EventStatus | null | undefined) {
    if (!status || status === 'confirmed') return null;
    const calledOff = isCalledOff(status);

    return { text: t(`planning.mark.${calledOff ? status : 'unconfirmed'}`), tone: calledOff ? 'danger' as const : 'warning' as const };
}

export const estimateText = (approximate: boolean | undefined) => (approximate ? t('planning.mark.estimate') : null);

export const eventOptionLabel = (event: { name: string; startDate: string; endDate: string; status?: EventStatus; approximate?: boolean }) => [event.name, eventDates(event), eventMark(event.status)?.text].filter(Boolean).join(' · ');
