import { useToast } from './useToast.js';

export function useMutation({ reload } = {}) {
    const toast = useToast();

    async function run(action, success = null) {
        let result;
        if (!(await toast.attempt(async () => { result = await action(); }))) return false;
        const message = typeof success === 'function' ? success(result) : success;
        if (message) toast.success(message);
        if (reload) await reload();
        return true;
    }

    return { run };
}
