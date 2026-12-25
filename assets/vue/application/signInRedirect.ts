import { watch } from 'vue';
import { sessionExpired } from '../infrastructure/http.ts';
import { visit } from './useNavigation.ts';

export function installSignInRedirect(): void {
    watch(sessionExpired, () => visit('/login'), { flush: 'sync' });
}
