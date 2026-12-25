import type { Cents } from './cents.ts';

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
    rate: number;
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
    rate: number;
    contribution: Cents;
    status: ArtistAuthorStatus;
    declaredIncome: Cents | null;
    declaredAt: string | null;
    commissions: PaidCommission[];
}

export interface ContributionYear {
    year: number;
    sales: number;
    commissions: number;
}

export interface ArtistAuthorOverview {
    years: ArtistAuthorYear[];
}

export function defaultPeriod(overview: UrssafOverview): DeclarationPeriod | null {
    return overview.pending[0] ?? overview.periods.find((period) => period.status === 'current') ?? overview.periods[0] ?? null;
}

export function otherPendingPeriods(pending: DeclarationPeriod[], shownKey: string | undefined): DeclarationPeriod[] {
    return pending.filter((period) => period.key !== shownKey);
}

export function defaultArtistYear(years: ArtistAuthorYear[]): ArtistAuthorYear | undefined {
    return years.findLast((year) => year.status === 'due' || year.status === 'changed') ?? years[0];
}
