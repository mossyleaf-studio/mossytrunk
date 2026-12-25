import { describe, expect, it } from 'vitest';
import { ref } from 'vue';
import type { Cents } from '../../domain/cents.ts';
import type { DeclarationPeriod, PeriodStatus, UrssafOverview } from '../../domain/accounting.ts';
import { usePeriodSelection } from './usePeriodSelection.ts';

const period = (key: string, status: PeriodStatus): DeclarationPeriod => ({ key, status, periodicity: 'monthly', year: 2026, index: 1, start: '2026-01-01', end: '2026-01-31', deadline: '2026-02-28', turnover: 0 as Cents, orderCount: 0, rate: 12.3, contribution: 0 as Cents, declaredTurnover: null, declaredAt: null, payments: {} });
const overview = (periods: DeclarationPeriod[], pending: DeclarationPeriod[] = []): UrssafOverview => ({ year: 2026, years: [2026], periodicity: 'monthly', periods, pending, yearTurnover: 0 as Cents, yearContribution: 0 as Cents });
const loaded = () => overview([period('2026-01', 'declared'), period('2026-02', 'current')], [period('2025-11', 'late'), period('2025-12', 'due')]);
const keys = ({ selected, otherPending }: ReturnType<typeof usePeriodSelection>) => [selected.value?.key, otherPending.value.map(({ key }) => key)];

describe('usePeriodSelection', () => {
    it('shows a picked pending period of another year and leaves it out of the other pending ones', () => {
        const selection = usePeriodSelection(ref(loaded()));
        selection.select('2025-12');
        expect(keys(selection)).toEqual(['2025-12', ['2025-11']]);
    });

    it('keeps the pick when the figures are reloaded', () => {
        const figures = ref(loaded());
        const selection = usePeriodSelection(figures);
        selection.select('2026-01');
        figures.value = loaded();
        expect(selection.selected.value?.key).toBe('2026-01');
    });

    it('goes back to the default period once the pick is cleared', () => {
        const selection = usePeriodSelection(ref(loaded()));
        selection.select('2026-01');
        selection.clear();
        expect(keys(selection)).toEqual(['2025-11', ['2025-12']]);
    });

    it('falls back to the default period when the reloaded figures no longer hold the pick', () => {
        const figures = ref(loaded());
        const selection = usePeriodSelection(figures);
        selection.select('2025-12');
        figures.value = overview([period('2026-02', 'current')]);
        expect(selection.selected.value?.key).toBe('2026-02');
    });
});
