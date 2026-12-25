import type { Cents } from './cents.ts';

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
    timing: string;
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

export interface EventDetail {
    id: string;
    name: string;
    location: string;
    startDate: string;
    endDate: string;
    expenses: EventExpense[];
    expensesTotal: Cents;
    timing: string;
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
