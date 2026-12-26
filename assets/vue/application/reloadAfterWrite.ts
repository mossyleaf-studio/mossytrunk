import { t } from '../i18n/index.ts';

interface Warns {
    warning: (message: string) => void;
}

export async function reloadAfterWrite(reload: () => Promise<unknown> | unknown, toast: Warns): Promise<void> {
    try {
        await reload();
    } catch {
        toast.warning(t('common.savedNotRefreshed'));
    }
}
