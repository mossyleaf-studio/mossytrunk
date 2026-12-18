import { getCurrentInstance, inject, provide, ref } from 'vue';
import { reloadAfterWrite } from './reloadAfterWrite.ts';
import { useToast } from './useToast.ts';

const BUSY = Symbol('mutationBusy');

export const useMutationBusy = () => inject(BUSY, ref(false));

export function useMutation({ reload }: { reload?: () => Promise<unknown> | unknown } = {}) {
    const toast = useToast();
    const busy = ref(false);
    if (getCurrentInstance()) provide(BUSY, busy);

    async function run<T>(action: () => Promise<T>, success: string | ((result: T) => string) | null = null, { undo }: { undo?: () => void } = {}): Promise<boolean> {
        if (busy.value) return false;
        busy.value = true;
        try {
            let result: T | undefined;
            if (!(await toast.attempt(async () => { result = await action(); }))) return false;
            const message = typeof success === 'function' ? success(result as T) : success;
            if (message) toast.success(message, { undo });
            if (reload) await reloadAfterWrite(reload, toast);
            return true;
        } finally {
            busy.value = false;
        }
    }

    return { run, busy };
}
