export const EVENT_STATUSES = ['to_apply', 'applied', 'confirmed', 'refused', 'dropped'] as const;
export type EventStatus = typeof EVENT_STATUSES[number];

const NEXT_STATUSES: Partial<Record<EventStatus, EventStatus[]>> = { to_apply: ['dropped', 'applied'], applied: ['refused', 'confirmed'], refused: ['to_apply'], dropped: ['to_apply'] };

export const nextStatuses = (status: EventStatus): EventStatus[] => NEXT_STATUSES[status] ?? [];

export const APPLICATION_CLOSINGS = ['day', 'until_event', 'not_announced'] as const;
export type ApplicationClosing = typeof APPLICATION_CLOSINGS[number];

export interface EventApplication {
    opensOn: string | null;
    closing: ApplicationClosing;
    closesOn: string | null;
    applicationLink: string | null;
}

export interface UnconfirmedEvent extends Omit<EventApplication, 'applicationLink'> {
    id: string;
    name: string;
    location: string;
    startDate: string;
    endDate: string;
    status: EventStatus;
    approximate: boolean;
    timing: 'upcoming' | 'ongoing' | 'past';
    priority: number;
    sentOn: string | null;
}

export interface EventRef {
    id: string;
    name: string;
    start: string;
    end: string;
    status: EventStatus;
    approximate: boolean;
}

export const hasApplication = (event: EventApplication) => Boolean(event.opensOn || event.closesOn || event.applicationLink || event.closing !== 'not_announced');

export function monthDates(month: string) {
    const [year = 0, number = 0] = month.split('-').map(Number);
    if (!year || !number) return { startDate: '', endDate: '' };
    const lastDay = new Date(Date.UTC(year, number, 0)).getUTCDate();

    return { startDate: `${month}-01`, endDate: `${month}-${lastDay}` };
}

export const isCalledOff = (status: EventStatus) => status === 'refused' || status === 'dropped';

export const closingDayOf = (event: UnconfirmedEvent): string | null => (event.closing === 'until_event' ? event.startDate : event.closesOn);

const NO_DATE_LEFT = '9999-99-99';

const nextDateOf = (event: UnconfirmedEvent, today: string): string => [event.opensOn, closingDayOf(event), event.startDate]
    .filter((day): day is string => day !== null && day >= today)
    .sort()[0] ?? NO_DATE_LEFT;

export const byWish = (today: string) => (a: UnconfirmedEvent, b: UnconfirmedEvent) => b.priority - a.priority
    || nextDateOf(a, today).localeCompare(nextDateOf(b, today))
    || a.startDate.localeCompare(b.startDate);

export const sortUnconfirmed = (events: UnconfirmedEvent[], today: string) => {
    const order = byWish(today);

    return [...events].sort((a, b) => Number(isCalledOff(a.status)) - Number(isCalledOff(b.status)) || order(a, b));
};
