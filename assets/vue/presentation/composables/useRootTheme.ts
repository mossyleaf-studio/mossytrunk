import { watch, type Ref } from 'vue';
import { isDark, type Theme } from '../../domain/theme.ts';

export function useRootTheme(theme: Readonly<Ref<Theme>>): void {
    watch(theme, (shown) => {
        const root = document.documentElement.style;
        root.setProperty('--theme-background', shown.background);
        root.setProperty('--theme-accent', shown.accent);
        root.setProperty('color-scheme', isDark(shown) ? 'dark' : 'light');
    }, { immediate: true });
}
