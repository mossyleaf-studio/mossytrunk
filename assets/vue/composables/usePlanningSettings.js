import { ref } from 'vue';
import { useApi } from './useApi.ts';

const SETTINGS_URL = '/api/planning-settings';

export function usePlanningSettings() {
    const api = useApi();
    const settings = ref(null);
    const loadError = ref(null);

    return {
        settings,
        loadError,
        load: () => api.load(SETTINGS_URL, settings, loadError),
        define: (payload) => api.put(SETTINGS_URL, payload),
    };
}
