import { ref } from 'vue';
import type { DesignRelease } from '../domain/planning.ts';
import { loadDesignRelease } from '../infrastructure/api/planning.ts';

export function useDesignRelease(designId: string) {
    const designRelease = ref<DesignRelease | null>(null);
    const loadError = ref<Error | null>(null);

    return { designRelease, loadError, load: () => loadDesignRelease(designId, designRelease, loadError) };
}
