import { reloadAfterWrite } from './reloadAfterWrite.ts';
import { useToast } from './useToast.ts';

type Reload = () => Promise<unknown> | unknown;

export function useSaved({ reload }: { reload?: Reload } = {}) {
    const toast = useToast();

    return async function done(message: string, reloadNow: Reload | null | undefined = reload): Promise<void> {
        toast.success(message);
        if (reloadNow) await reloadAfterWrite(reloadNow, toast);
    };
}
