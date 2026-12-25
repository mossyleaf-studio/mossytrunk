import { ref } from 'vue';
import type { Dashboard } from '../domain/dashboard.ts';
import { loadDashboard } from '../infrastructure/api/dashboard.ts';

export function useDashboard() {
    const dashboard = ref<Dashboard | null>(null);
    const loadError = ref<Error | null>(null);

    async function load(year: number | null = null) {
        await loadDashboard(year, dashboard, loadError);
    }

    return { dashboard, loadError, load };
}
