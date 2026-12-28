import { t } from '../../../i18n/index.ts';
import { formatDate, formatDateSpan, formatLongMonth } from '../../../i18n/useDate.ts';
import type { EventApplication, EventStatus } from '../../../domain/eventApplication.ts';

export const eventDates = (event: { startDate: string; endDate: string; approximate?: boolean }) => (event.approximate
    ? t('events.dates.approximate', { month: formatLongMonth(event.startDate) })
    : formatDateSpan(event.startDate, event.endDate));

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
