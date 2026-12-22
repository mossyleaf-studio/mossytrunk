import type { Cents } from '../composables/cents.ts';

export type Periodicity = 'monthly' | 'quarterly';

export type PeriodStatus = 'upcoming' | 'current' | 'due' | 'late' | 'declared' | 'changed' | 'inactive';

export interface DeclarationPeriod {
    key: string;
    periodicity: Periodicity;
    year: number;
    index: number;
    start: string;
    end: string;
    deadline: string;
    turnover: Cents;
    orderCount: number;
    contribution: Cents;
    status: PeriodStatus;
    declaredTurnover: Cents | null;
    declaredAt: string | null;
    payments: Record<string, Cents>;
}

export interface UrssafOverview {
    year: number;
    years: number[];
    periodicity: Periodicity;
    rate: number;
    periods: DeclarationPeriod[];
    pending: DeclarationPeriod[];
    yearTurnover: Cents;
    yearContribution: Cents;
}

export interface PaidCommission {
    id: string;
    title: string;
    customerName: string;
    paidOn: string;
    total: Cents;
}

export type ArtistAuthorStatus = Extract<PeriodStatus, 'current' | 'due' | 'declared' | 'changed'>;

export interface ArtistAuthorYear {
    year: number;
    income: Cents;
    status: ArtistAuthorStatus;
    declaredIncome: Cents | null;
    declaredAt: string | null;
    commissions: PaidCommission[];
}

export interface ArtistAuthorOverview {
    years: ArtistAuthorYear[];
}
