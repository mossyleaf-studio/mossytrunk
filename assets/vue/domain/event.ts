import { isCalledOff, type EventApplication, type EventStatus, type UnconfirmedEvent } from './eventApplication.ts';
import type { Cents } from './cents.ts';

export type EventTiming = 'upcoming' | 'ongoing' | 'past';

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
    priority: number;
    attendance: number | null;
    notes: string | null;
    sentOn: string | null;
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
    priority: number | null | undefined;
    attendance: number | null | undefined;
    notes: string | null;
}

export type EventDays = Pick<EventPayload, 'startDate' | 'endDate'>;

export const withStatus = (event: EventDetail, status: EventStatus, days?: EventDays): EventPayload => ({
    name: event.name,
    location: event.location,
    startDate: event.startDate,
    endDate: event.endDate,
    approximate: event.approximate,
    readyDaysBefore: event.readyDaysBefore,
    opensOn: event.opensOn,
    closing: event.closing,
    closesOn: event.closesOn,
    applicationLink: event.applicationLink,
    priority: event.priority,
    attendance: event.attendance,
    notes: event.notes,
    ...(days ? { ...days, approximate: false } : {}),
    status,
});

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

export type EventChoice = Pick<EventSummary, 'id' | 'name' | 'location' | 'startDate' | 'endDate' | 'timing'> & { status: EventStatus; approximate: boolean };

export const eventChoices = (confirmed: EventSummary[], unconfirmed: UnconfirmedEvent[]): EventChoice[] => [
    ...confirmed.map((event): EventChoice => ({ ...event, status: 'confirmed', approximate: false })),
    ...unconfirmed.filter((event) => !isCalledOff(event.status)),
].sort((a, b) => a.startDate.localeCompare(b.startDate));

const keepingChosen = <T extends { id: string }, C extends { id: string }>(offered: T[], chosen?: C | null): (T | C)[] => (chosen && !offered.some((event) => event.id === chosen.id)
    ? [chosen, ...offered]
    : offered);

export const restockEventOptions = <T extends { id: string; timing: EventTiming }, C extends { id: string }>(events: T[], chosen?: C | null) => keepingChosen(events.filter((event) => event.timing === 'upcoming'), chosen);

export const releaseEventOptions = <T extends { id: string; timing: EventTiming; startDate: string }, C extends { id: string }>(events: T[], chosen?: C | null) => keepingChosen(events.filter((event) => event.timing !== 'past').sort((a, b) => a.startDate.localeCompare(b.startDate)), chosen);
