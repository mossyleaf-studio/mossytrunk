import { getCurrentInstance, inject, provide, ref, type Ref } from 'vue';
import { reloadAfterWrite } from './reloadAfterWrite.ts';
import { useToast } from './useToast.ts';

const BUSY = Symbol('mutationBusy');

export const useMutationBusy = () => inject(BUSY, ref(false));

export function useMutation({ reload, busy = ref(false) }: { reload?: () => unknown; busy?: Ref<boolean> | undefined } = {}) {
    const toast = useToast();
    if (getCurrentInstance()) provide(BUSY, busy);

    async function run<T>(action: () => Promise<T>, success: string | ((result: T) => string) | null = null, { undo }: { undo?: (() => void) | undefined } = {}): Promise<boolean> {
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

    async function hold(action: () => Promise<unknown>) {
        if (busy.value) return;
        busy.value = true;
        try {
            await action();
        } finally {
            busy.value = false;
        }
    }

    return { run, hold, busy };
}
