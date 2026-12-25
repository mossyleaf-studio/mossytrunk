import { ref } from 'vue';
import type { Dashboard } from '../domain/dashboard.ts';
import { useApi } from '../infrastructure/useApi.ts';
import { formatMonth } from '../i18n/useDate.ts';

export function monthName(month: number): string {
    return formatMonth(`2000-${String(month).padStart(2, '0')}`);
}

export function useDashboard() {
    const api = useApi();
    const dashboard = ref<Dashboard | null>(null);
    const loadError = ref<Error | null>(null);

    async function load(year: number | null = null) {
        await api.load(`/api/dashboard${year ? `?year=${year}` : ''}`, dashboard, loadError);
    }

    return { dashboard, loadError, load };
}
