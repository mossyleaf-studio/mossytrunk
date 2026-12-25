import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import { defaultArtistYear, defaultPeriod, otherPendingPeriods, type ArtistAuthorStatus, type DeclarationPeriod, type PeriodStatus, type UrssafOverview } from './accounting.ts';

const period = (key: string, status: PeriodStatus): DeclarationPeriod => ({ key, status, periodicity: 'monthly', year: 2026, index: 1, start: '2026-01-01', end: '2026-01-31', deadline: '2026-02-28', turnover: 0 as Cents, orderCount: 0, rate: 12.3, contribution: 0 as Cents, declaredTurnover: null, declaredAt: null, payments: {} });
const overview = (periods: DeclarationPeriod[], pending: DeclarationPeriod[] = []): UrssafOverview => ({ year: 2026, years: [2026], periodicity: 'monthly', periods, pending, yearTurnover: 0 as Cents, yearContribution: 0 as Cents });

describe('the declaration period shown first', () => {
    const declared = period('2026-01', 'declared');
    const current = period('2026-02', 'current');

    it('is the first pending one', () => {
        expect(defaultPeriod(overview([declared, current], [period('2025-11', 'late'), period('2025-12', 'due')]))?.key).toBe('2025-11');
    });

    it('is the current one when nothing is pending', () => {
        expect(defaultPeriod(overview([declared, current]))?.key).toBe('2026-02');
    });

    it('is the first of the year when none is current', () => {
        expect(defaultPeriod(overview([declared, period('2026-02', 'declared')]))?.key).toBe('2026-01');
    });

    it('is none without any period', () => {
        expect(defaultPeriod(overview([]))).toBeNull();
    });
});

describe('the other pending periods', () => {
    const pending = [period('2025-11', 'late'), period('2025-12', 'due'), period('2026-01', 'due')];

    it('are all of them but the one shown, in the same order', () => {
        expect(otherPendingPeriods(pending, '2025-12').map(({ key }) => key)).toEqual(['2025-11', '2026-01']);
    });

    it('are all of them when the one shown is not pending', () => {
        expect(otherPendingPeriods(pending, '2026-02')).toEqual(pending);
        expect(otherPendingPeriods(pending, undefined)).toEqual(pending);
    });
});

const years = (...statuses: ArtistAuthorStatus[]) => statuses.map((status, index) => ({ year: 2026 - index, status, income: 0 as Cents, rate: 12.17, contribution: 0 as Cents, declaredIncome: null, declaredAt: null, commissions: [] }));

describe('the artist-author year shown first', () => {
    it('is the oldest year to declare or changed', () => {
        expect(defaultArtistYear(years('current', 'due', 'changed', 'declared'))?.year).toBe(2024);
    });

    it('is the current year when nothing waits', () => {
        expect(defaultArtistYear(years('current', 'declared'))?.year).toBe(2026);
    });
});
