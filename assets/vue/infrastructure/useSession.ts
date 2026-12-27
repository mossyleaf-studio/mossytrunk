import type { Theme } from '../domain/theme.ts';
import { isFields } from './payloadGuards.ts';

export interface Session {
    email: string;
    workspace: string;
    language: string | null;
    theme: Theme | null;
    logoutToken: string;
    accountsUrl: string;
}

const isSession = (value: unknown): value is Session => isFields(value);

let cached: { text: string; value: Session | null } | null = null;

export function useSession(): Session | null {
    const element = document.getElementById('app-session');
    if (!element) return null;

    const text = element.textContent;
    if (cached?.text !== text) {
        const value: unknown = JSON.parse(text);
        cached = { text, value: isSession(value) ? value : null };
    }

    return cached.value;
}

export function updateSession(patch: Partial<Session>): void {
    const element = document.getElementById('app-session');
    if (element) element.textContent = JSON.stringify({ ...useSession(), ...patch });
}
