import { shallowRef } from 'vue';
import { THEMES, type Theme } from '../domain/theme.ts';
import { useApi } from './useApi.ts';
import { updateSession, useSession } from './useSession.ts';

export const savedTheme = shallowRef<Theme>(THEMES[0]);

let savedHere: Theme | null = null;

export function readSavedTheme(): void {
    savedTheme.value = savedHere ?? useSession()?.theme ?? THEMES[0];
}

export async function saveTheme({ background, accent }: Theme): Promise<void> {
    const theme = { background, accent };
    await useApi().put('/api/me/theme', theme);
    savedHere = theme;
    updateSession({ theme });
    readSavedTheme();
}
