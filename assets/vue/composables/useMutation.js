import { getCurrentInstance, inject, provide, ref } from 'vue';
import { reloadAfterWrite } from './reloadAfterWrite.ts';
import { useToast } from './useToast.js';

const BUSY = Symbol('mutationBusy');

export const useMutationBusy = () => inject(BUSY, ref(false));

export function useMutation({ reload } = {}) {
    const toast = useToast();
    const busy = ref(false);
    if (getCurrentInstance()) provide(BUSY, busy);

    async function run(action, success = null, { undo } = {}) {
        if (busy.value) return false;
        busy.value = true;
        try {
            let result;
            if (!(await toast.attempt(async () => { result = await action(); }))) return false;
            const message = typeof success === 'function' ? success(result) : success;
            if (message) toast.success(message, { undo });
            if (reload) await reloadAfterWrite(reload, toast);
            return true;
        } finally {
            busy.value = false;
        }
    }

    return { run, busy };
}
