import { cancelRestock, saveRestock, tickRestock } from '../infrastructure/api/planning.ts';

export function useRestockWrites() {
    return { save: saveRestock, cancel: cancelRestock, tick: tickRestock };
}
