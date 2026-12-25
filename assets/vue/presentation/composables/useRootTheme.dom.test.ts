import { describe, expect, it } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import { THEMES } from '../../domain/theme.ts';
import { useRootTheme } from './useRootTheme.ts';

describe('useRootTheme', () => {
    it('paints <html> at once and on each change, leaving its other properties alone', async () => {
        const style = document.documentElement.style;
        style.setProperty('--selection-bar-size', '2rem');
        const theme = ref(THEMES[0]);
        const scope = effectScope();

        scope.run(() => useRootTheme(theme));
        expect(style.getPropertyValue('--theme-background')).toBe(THEMES[0].background);
        expect(style.getPropertyValue('--theme-accent')).toBe(THEMES[0].accent);
        expect(style.getPropertyValue('color-scheme')).toBe('light');

        theme.value = THEMES[4];
        await nextTick();

        expect(style.getPropertyValue('--theme-background')).toBe(THEMES[4].background);
        expect(style.getPropertyValue('color-scheme')).toBe('dark');
        expect(style.getPropertyValue('--selection-bar-size')).toBe('2rem');
        scope.stop();
    });
});
