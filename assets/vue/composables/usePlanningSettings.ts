import { ref } from 'vue';
import type { PlanningSettings } from '../types/planning.ts';
import { useApi } from './useApi.ts';

const SETTINGS_URL = '/api/planning-settings';

export function usePlanningSettings() {
    const api = useApi();
    const settings = ref<PlanningSettings | null>(null);
    const loadError = ref<Error | null>(null);

    return {
        settings,
        loadError,
        load: () => api.load(SETTINGS_URL, settings, loadError),
        define: (payload: Record<string, unknown>) => api.put(SETTINGS_URL, payload),
    };
}
