export interface Theme {
    background: string;
    accent: string;
}

export interface Session {
    email: string;
    workspace: string;
    language: string | null;
    theme: Theme | null;
    newProductPage: boolean;
    logoutToken: string;
    accountsUrl: string;
}

let cached: { text: string | null; value: Session } | null = null;

export function useSession(): Session | null {
    const element = document.getElementById('app-session');
    if (!element) return null;

    const text = element.textContent;
    if (cached?.text !== text) cached = { text, value: JSON.parse(text ?? 'null') };

    return cached.value;
}

export function updateSession(patch: Partial<Session>): void {
    const element = document.getElementById('app-session');
    if (element) element.textContent = JSON.stringify({ ...useSession(), ...patch });
}
