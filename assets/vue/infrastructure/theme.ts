import { shallowRef } from 'vue';
import { DEFAULT_THEME, type Theme } from '../domain/theme.ts';
import { request } from './http.ts';
import { updateSession, useSession } from './useSession.ts';

export const savedTheme = shallowRef<Theme>(DEFAULT_THEME);

let savedHere: Theme | null = null;
let lastSent: Promise<unknown> = Promise.resolve();

export function readSavedTheme(): void {
    savedTheme.value = savedHere ?? useSession()?.theme ?? DEFAULT_THEME;
}

export async function saveTheme({ background, accent }: Theme): Promise<void> {
    const theme = { background, accent };
    const sent = lastSent.then(() => request('PUT', '/api/me/theme', theme));
    lastSent = sent.catch(() => {});
    await sent;
    savedHere = theme;
    updateSession({ theme });
    readSavedTheme();
}
