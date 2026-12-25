import { ref } from 'vue';
import type { ContributionYear } from '../domain/accounting.ts';
import { defineContributionRates, loadContributionRates } from '../infrastructure/api/accounting.ts';

export function useContributionRates() {
    const rates = ref<{ years: ContributionYear[] } | null>(null);
    const loadError = ref<Error | null>(null);

    return {
        rates,
        loadError,
        load: () => loadContributionRates(rates, loadError),
        define: defineContributionRates,
    };
}
