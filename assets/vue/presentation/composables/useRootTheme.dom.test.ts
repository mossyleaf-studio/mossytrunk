import { describe, expect, it } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import { present } from '../../domain/present.ts';
import { DEFAULT_THEME, THEMES } from '../../domain/theme.ts';
import { useRootTheme } from './useRootTheme.ts';

describe('useRootTheme', () => {
    it('paints <html> at once and on each change, leaving its other properties alone', async () => {
        const style = document.documentElement.style;
        style.setProperty('--selection-bar-size', '2rem');
        const theme = ref(DEFAULT_THEME);
        const scope = effectScope();

        scope.run(() => useRootTheme(theme));
        expect(style.getPropertyValue('--theme-background')).toBe(DEFAULT_THEME.background);
        expect(style.getPropertyValue('--theme-accent')).toBe(DEFAULT_THEME.accent);
        expect(style.getPropertyValue('color-scheme')).toBe('light');

        const night = present(THEMES[4]);
        theme.value = night;
        await nextTick();

        expect(style.getPropertyValue('--theme-background')).toBe(night.background);
        expect(style.getPropertyValue('color-scheme')).toBe('dark');
        expect(style.getPropertyValue('--selection-bar-size')).toBe('2rem');
        scope.stop();
    });
});
