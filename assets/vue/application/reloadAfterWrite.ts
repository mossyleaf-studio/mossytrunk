import { t } from '../i18n/index.js';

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
