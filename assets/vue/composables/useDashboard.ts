import { ref } from 'vue';
import { useApi } from './useApi.ts';
import { formatMonth } from './useDate.ts';

export function monthName(month: number): string {
    return formatMonth(`2000-${String(month).padStart(2, '0')}`);
}

export function useDashboard() {
    const api = useApi();
    const dashboard = ref<unknown>(null);
    const loadError = ref<Error | null>(null);

    async function load(year: number | null = null) {
        await api.load(`/api/dashboard${year ? `?year=${year}` : ''}`, dashboard, loadError);
    }

    return { dashboard, loadError, load };
}
