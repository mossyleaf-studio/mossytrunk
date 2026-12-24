import { ref } from 'vue';
import type { ContributionYear } from '../domain/accounting.ts';
import { useApi } from '../infrastructure/useApi.ts';

const RATES_URL = '/api/accounting/contribution-rates';

export function useContributionRates() {
    const api = useApi();
    const rates = ref<{ years: ContributionYear[] } | null>(null);
    const loadError = ref<Error | null>(null);

    return {
        rates,
        loadError,
        load: () => api.load(RATES_URL, rates, loadError),
        define: (years: ContributionYear[]) => api.put(RATES_URL, { years }),
    };
}
