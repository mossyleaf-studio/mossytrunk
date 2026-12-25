import { ref } from 'vue';
import type { Planning } from '../domain/planning.ts';
import { loadPlanning } from '../infrastructure/api/planning.ts';

export function usePlanning() {
    const planning = ref<Planning | null>(null);
    const loadError = ref<Error | null>(null);

    return { planning, loadError, load: () => loadPlanning(planning, loadError) };
}
