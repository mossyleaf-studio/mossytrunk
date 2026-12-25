import { saveLanguage } from '../infrastructure/api/language.ts';
import { writeLocaleCookie } from '../infrastructure/localeCookie.ts';
import { useSession } from '../infrastructure/useSession.ts';
import { visit } from './useNavigation.ts';

export function useLanguage() {
    const session = useSession();

    async function choose(language: string): Promise<void> {
        writeLocaleCookie(language);
        if (session) {
            await saveLanguage(language);
        }
        visit(`${window.location.pathname}${window.location.search}`);
    }

    return { choose };
}
