import { ref } from 'vue';
import { firstError } from './loadErrors.ts';
import { useApi } from './useApi.ts';
import { t } from '../i18n/index.js';
import { capitalize, formatLongMonth, formatMonth } from './useDate.ts';

export const PERIOD_STATUSES = {
    declared: { tone: 'success' },
    changed: { tone: 'warning' },
    late: { tone: 'danger' },
    due: { tone: 'warning' },
    current: { tone: 'neutral' },
    upcoming: { tone: 'neutral' },
    inactive: { tone: 'neutral' },
};

export function periodStatusLabel(status) {
    return t(`accounting.status.${status}`);
}

export function periodLabel(period) {
    if (period.periodicity === 'monthly') {
        return capitalize(formatLongMonth(period.start));
    }
    return t(period.index === 1 ? 'accounting.period.firstQuarter' : 'accounting.period.quarter', { index: period.index, year: period.year });
}

export function periodOf(period) {
    if (period.periodicity === 'monthly') {
        const month = formatLongMonth(period.start);
        return t(/^[aeiou]/i.test(month) ? 'accounting.period.ofMonthElided' : 'accounting.period.ofMonth', { month });
    }
    return t(period.index === 1 ? 'accounting.period.ofFirstQuarter' : 'accounting.period.ofQuarter', { index: period.index, year: period.year });
}

export function periodShortLabel(period) {
    return period.periodicity === 'monthly' ? formatMonth(period.start) : t('accounting.period.shortQuarter', { index: period.index });
}

export function useAccounting() {
    const api = useApi();
    const overview = ref(null);
    const potential = ref(null);
    const overviewError = ref(null);
    const potentialError = ref(null);
    const loadError = firstError(overviewError, potentialError);

    async function load(year = null) {
        await api.load(`/api/accounting/urssaf${year ? `?year=${year}` : ''}`, overview, overviewError);
    }

    const loadPotential = () => api.load('/api/accounting/stock-potential', potential, potentialError);

    return {
        overview,
        potential,
        loadError,
        load,
        loadPotential,
        setPeriodicity: (periodicity) => api.put('/api/accounting/urssaf/periodicity', { periodicity }),
        declare: (key) => api.put(`/api/accounting/urssaf/${key}/declaration`),
        withdraw: (key) => api.del(`/api/accounting/urssaf/${key}/declaration`),
        exportUrl: (from, to) => `/api/accounting/orders.csv?from=${from}&to=${to}`,
    };
}
