import { describe, expect, it } from 'vitest';
import { isDark, presetOf, THEMES, themeNamed } from './theme.ts';
import { present } from './present.ts';

const accent = '#5b7f3a';

describe('theme', () => {
    it.each([
        ['#1d201b', true],
        ['#f5f5f3', false],
        ['#9a9a95', false],
        ['#000000', true],
        ['#ffffff', false],
    ])('tells whether %s is dark', (background, dark) => {
        expect(isDark({ background, accent })).toBe(dark);
    });

    it('names the preset having both colours', () => {
        const { background, accent: terracotta } = present(THEMES[1]);

        expect(presetOf({ background, accent: terracotta })).toBe('terracotta');
        expect(presetOf({ background, accent })).toBe('');
    });

    it('finds a preset by its name', () => {
        expect(themeNamed('night')).toBe(THEMES[4]);
        expect(themeNamed('none')).toBeUndefined();
    });
});
