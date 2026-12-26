import type { DeclarationPeriod, PeriodStatus } from '../../domain/accounting.ts';
import { t } from '../../i18n/index.ts';
import { capitalize, formatLongMonth, formatMonth } from '../../i18n/useDate.ts';

export const PERIOD_STATUSES: Record<PeriodStatus, { tone: 'success' | 'warning' | 'danger' | 'neutral' }> = {
    declared: { tone: 'success' },
    changed: { tone: 'warning' },
    late: { tone: 'danger' },
    due: { tone: 'warning' },
    current: { tone: 'neutral' },
    upcoming: { tone: 'neutral' },
    inactive: { tone: 'neutral' },
};

export function periodStatusLabel(status: PeriodStatus) {
    return t(`accounting.status.${status}`);
}

type PeriodNaming = Pick<DeclarationPeriod, 'periodicity' | 'start' | 'index' | 'year'>;

export function periodLabel(period: PeriodNaming) {
    if (period.periodicity === 'monthly') {
        return capitalize(formatLongMonth(period.start));
    }
    return t(period.index === 1 ? 'accounting.period.firstQuarter' : 'accounting.period.quarter', { index: period.index, year: period.year });
}

export function periodOf(period: PeriodNaming) {
    if (period.periodicity === 'monthly') {
        const month = formatLongMonth(period.start);
        return t(/^[aeiou]/i.test(month) ? 'accounting.period.ofMonthElided' : 'accounting.period.ofMonth', { month });
    }
    return t(period.index === 1 ? 'accounting.period.ofFirstQuarter' : 'accounting.period.ofQuarter', { index: period.index, year: period.year });
}

export function periodShortLabel(period: Pick<DeclarationPeriod, 'periodicity' | 'start' | 'index'>) {
    return period.periodicity === 'monthly' ? formatMonth(period.start) : t('accounting.period.shortQuarter', { index: period.index });
}
