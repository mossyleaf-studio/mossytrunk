import { ref } from 'vue';
import type { DeclarationPeriod, Periodicity, PeriodStatus, UrssafOverview } from '../types/accounting.ts';
import type { ProductPotential } from '../types/product.ts';
import { firstError } from './loadErrors.ts';
import { useApi } from './useApi.ts';
import { t } from '../i18n/index.js';
import { capitalize, formatLongMonth, formatMonth, formatMonthName } from './useDate.ts';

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

export function periodNamed(period: PeriodNaming) {
    if (period.periodicity === 'monthly') {
        return formatMonthName(period.start);
    }
    return t(period.index === 1 ? 'accounting.period.namedFirstQuarter' : 'accounting.period.namedQuarter', { index: period.index });
}

const FOLDED_STATUSES: PeriodStatus[] = ['inactive', 'upcoming'];

export function foldPeriods(periods: DeclarationPeriod[]) {
    const groups: DeclarationPeriod[][] = [];
    for (const period of periods) {
        const last = groups.at(-1);
        if (last && FOLDED_STATUSES.includes(period.status) && last[0].status === period.status) {
            last.push(period);
        } else {
            groups.push([period]);
        }
    }
    return groups;
}

export function useAccounting() {
    const api = useApi();
    const overview = ref<UrssafOverview | null>(null);
    const potential = ref<ProductPotential | null>(null);
    const overviewError = ref<Error | null>(null);
    const potentialError = ref<Error | null>(null);
    const loadError = firstError(overviewError, potentialError);

    async function load(year: number | null = null) {
        await api.load(`/api/accounting/urssaf${year ? `?year=${year}` : ''}`, overview, overviewError);
    }

    const loadPotential = () => api.load('/api/accounting/stock-potential', potential, potentialError);

    return {
        overview,
        potential,
        loadError,
        load,
        loadPotential,
        setPeriodicity: (periodicity: Periodicity) => api.put('/api/accounting/urssaf/periodicity', { periodicity }),
        declare: (key: string) => api.put(`/api/accounting/urssaf/${key}/declaration`),
        withdraw: (key: string) => api.del(`/api/accounting/urssaf/${key}/declaration`),
        exportUrl: (from: string, to: string) => `/api/accounting/orders.csv?from=${from}&to=${to}`,
    };
}
