import { reloadAfterWrite } from './reloadAfterWrite.ts';
import { useToast } from './useToast.js';

export function useSaved({ reload } = {}) {
    const toast = useToast();

    return async function done(message, reloadNow = reload) {
        toast.success(message);
        if (reloadNow) await reloadAfterWrite(reloadNow, toast);
    };
}
