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
