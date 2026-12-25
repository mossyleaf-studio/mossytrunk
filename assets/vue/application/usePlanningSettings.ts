import { ref } from 'vue';
import type { PlanningSettings } from '../domain/planning.ts';
import { definePlanningSettings, loadPlanningSettings } from '../infrastructure/api/planning.ts';

export function usePlanningSettings() {
    const settings = ref<PlanningSettings | null>(null);
    const loadError = ref<Error | null>(null);

    return { settings, loadError, load: () => loadPlanningSettings(settings, loadError), define: definePlanningSettings };
}
