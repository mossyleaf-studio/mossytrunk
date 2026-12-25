import { ref } from 'vue';
import type { Design } from '../domain/design.ts';
import { deleteDesign, loadDesign, setDesignCurrent, updateDesign, validateDesign } from '../infrastructure/api/designs.ts';

export function useDesign(designId: string) {
    const design = ref<Design | null>(null);
    const loadError = ref<Error | null>(null);
    const load = () => loadDesign(designId, design, loadError);

    return { design, loadError, load, update: updateDesign, remove: deleteDesign, workOn: setDesignCurrent, validate: validateDesign };
}
