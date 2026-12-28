import type { Cents } from './cents.ts';

export type EventTiming = 'upcoming' | 'ongoing' | 'past';

export const EVENT_STATUSES = ['to_apply', 'applied', 'confirmed', 'refused', 'dropped'] as const;
export type EventStatus = typeof EVENT_STATUSES[number];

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
}

export interface EventSummary {
    id: string;
    name: string;
    location: string;
    startDate: string;
    endDate: string;
    days: number;
    expensesTotal: Cents;
    orderCount: number;
    turnover: Cents;
    costOfGoods: Cents;
    urssaf: Cents;
    result: Cents;
    timing: EventTiming;
    unexplainedUnits: number;
}

export interface EventExpense {
    id: string;
    label: string;
    amount: Cents;
    fullAmount: Cents;
    sharedBy: number;
    sharedOverEvents: number | null;
    sharedUntil: string | null;
    own: boolean;
    originId: string;
    originName: string;
}

export interface EventDonation {
    id: string;
    label: string | null;
    amount: Cents;
}

export interface EventDetail extends EventApplication {
    status: EventStatus;
    approximate: boolean;
    id: string;
    name: string;
    location: string;
    startDate: string;
    endDate: string;
    expenses: EventExpense[];
    expensesTotal: Cents;
    timing: EventTiming;
    donations: EventDonation[];
    donationsTotal: Cents;
    readyDaysBefore: number | null;
    readyBy: string;
}

export interface SalesTarget {
    expenses: Cents;
    days: number;
    urssafRate: number;
    costRate: number;
    usualPerDay: Cents | null;
    basedOnEvents: number;
    total: Cents | null;
    perDay: Cents | null;
    sold: Cents;
    daysLeft: number;
    remaining: Cents | null;
    remainingPerDay: Cents | null;
}

export const takesEvent = (channelKind: string | undefined): boolean => (channelKind ?? 'market') === 'market';

export const eventOn = (events: Pick<EventSummary, 'id' | 'startDate' | 'endDate'>[], day: string): string => events.find((event) => event.startDate <= day && day <= event.endDate)?.id ?? '';
export interface EventPayload extends EventApplication {
    status: EventStatus;
    approximate: boolean;
    name: string;
    location: string;
    startDate: string;
    endDate: string;
    readyDaysBefore: number | null | undefined;
}

export interface ExpensePayload {
    label: string;
    amount: Cents;
    sharedOverEvents: number | null;
    sharedUntil: string | null;
}

export interface DonationPayload {
    label: string | null;
    amount: Cents;
}

export const upcomingEvents = (events: EventSummary[]) => events
    .filter((event) => event.timing !== 'past')
    .sort((a, b) => a.startDate.localeCompare(b.startDate));

export const pastEvents = (events: EventSummary[]) => events
    .filter((event) => event.timing === 'past')
    .sort((a, b) => b.startDate.localeCompare(a.startDate));

type EventOption = Pick<EventSummary, 'id' | 'name'>;

const keepingChosen = (offered: EventOption[], chosen?: EventOption | null) => (chosen && !offered.some((event) => event.id === chosen.id)
    ? [chosen, ...offered]
    : offered);

export const restockEventOptions = (events: EventSummary[], chosen?: EventOption | null) => keepingChosen(events.filter((event) => event.timing === 'upcoming'), chosen);

export const releaseEventOptions = (events: EventSummary[], chosen?: EventOption | null) => keepingChosen(upcomingEvents(events), chosen);

export const hasApplication = (event: EventApplication) => Boolean(event.opensOn || event.closesOn || event.applicationLink || event.closing !== 'not_announced');

export function monthDates(month: string) {
    const [year = 0, number = 0] = month.split('-').map(Number);
    if (!year || !number) return { startDate: '', endDate: '' };
    const lastDay = new Date(Date.UTC(year, number, 0)).getUTCDate();

    return { startDate: `${month}-01`, endDate: `${month}-${lastDay}` };
}

const isClosedCase = (status: EventStatus) => Number(status === 'refused' || status === 'dropped');

export const sortUnconfirmed = (events: UnconfirmedEvent[]) => [...events]
    .sort((a, b) => isClosedCase(a.status) - isClosedCase(b.status) || a.startDate.localeCompare(b.startDate));
