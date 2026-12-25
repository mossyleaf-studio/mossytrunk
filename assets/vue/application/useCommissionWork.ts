import { loadCommissionWork, previewCommissionWork, removeCommissionWork, saveCommissionWork, tickCommissionWork } from '../infrastructure/api/planning.ts';

export function useCommissionWork() {
    return { load: loadCommissionWork, preview: previewCommissionWork, save: saveCommissionWork, tick: tickCommissionWork, remove: removeCommissionWork };
}
