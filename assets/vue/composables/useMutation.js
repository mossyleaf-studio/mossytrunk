import { ref } from 'vue';
import { useToast } from './useToast.js';

export function useMutation({ reload } = {}) {
    const toast = useToast();
    const busy = ref(false);

    async function run(action, success = null) {
        if (busy.value) return false;
        busy.value = true;
        try {
            let result;
            if (!(await toast.attempt(async () => { result = await action(); }))) return false;
            const message = typeof success === 'function' ? success(result) : success;
            if (message) toast.success(message);
            try {
                if (reload) await reload();
            } catch {
                return true;
            }
            return true;
        } finally {
            busy.value = false;
        }
    }

    return { run, busy };
}
