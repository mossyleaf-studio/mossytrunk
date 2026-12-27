import { saveLanguage } from '../infrastructure/api/language.ts';
import { writeLocaleCookie } from '../infrastructure/localeCookie.ts';
import { useSession } from '../infrastructure/useSession.ts';
import { visit } from './useNavigation.ts';
import { useToast } from './useToast.ts';

let failureToast: number | undefined;

export function useLanguage() {
    const session = useSession();
    const { attempt, dismiss, toasts } = useToast();

    async function saveOnAccount(language: string): Promise<boolean> {
        if (failureToast !== undefined) dismiss(failureToast);
        const saved = await attempt(() => saveLanguage(language));
        failureToast = saved ? undefined : toasts.at(-1)?.id;
        return saved;
    }

    async function choose(language: string): Promise<void> {
        if (session && !(await saveOnAccount(language))) return;
        writeLocaleCookie(language);
        visit(`${window.location.pathname}${window.location.search}`);
    }

    return { choose };
}
