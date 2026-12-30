import { Check, Send, X } from '@lucide/vue';
import { t } from '../../../i18n/index.ts';
import { formatDate, formatDateSpan, formatLongMonth, formatNearDay } from '../../../i18n/useDate.ts';
import { intlLocale } from '../../../i18n/locale.ts';
import type { Reading } from '../../../domain/eventCalendar.ts';
import { isCalledOff, type EventApplication, type EventStatus } from '../../../domain/eventApplication.ts';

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

export const STATUS_ICONS = { to_apply: null, applied: Send, confirmed: Check, refused: X, dropped: X };

export function shortReading(reading: Reading, today: string): string {
    if (reading.kind === 'opens' || reading.kind === 'sent') return t(`events.reading.${reading.kind}`, { day: formatNearDay(reading.day, today) });
    if (reading.kind === 'none') return '—';
    if (reading.kind !== 'daysLeft') return t(`events.reading.${reading.kind}`);
    if (reading.days > 1) return t('events.reading.daysLeft', { n: reading.days });

    return t(reading.days === 0 ? 'events.reading.lastDay' : 'events.reading.tomorrow');
}

export const inDaysText = (days: number) => {
    if (days > 1) return t('events.application.inDays', { n: days });

    return t(days === 0 ? 'events.application.today' : 'events.application.tomorrow');
};

export function eventMark(status: EventStatus | null | undefined) {
    if (!status || status === 'confirmed') return null;
    const calledOff = isCalledOff(status);

    return { text: t(`planning.mark.${calledOff ? status : 'unconfirmed'}`), tone: calledOff ? 'danger' as const : 'warning' as const };
}

export const estimateText = (approximate: boolean | undefined) => (approximate ? t('planning.mark.estimate') : null);

export const eventOptionLabel = (event: { name: string; startDate: string; endDate: string; status?: EventStatus; approximate?: boolean }) => [event.name, eventDates(event), eventMark(event.status)?.text].filter(Boolean).join(' · ');
