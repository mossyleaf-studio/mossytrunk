export interface Theme {
    background: string;
    accent: string;
}

export const DEFAULT_THEME = { name: 'moss', background: '#f5f5f3', accent: '#5b7f3a' };

export const THEMES = [
    DEFAULT_THEME,
    { name: 'terracotta', background: '#f7f2ec', accent: '#b0532c' },
    { name: 'fjord', background: '#eef2f5', accent: '#2f6a8f' },
    { name: 'plum', background: '#f6f2f6', accent: '#7a4d84' },
    { name: 'night', background: '#1d201b', accent: '#93bb6c' },
];

const DARK_LUMINANCE = 0.24;

const linear = (channel: number): number => (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);

const channelAt = (color: string, start: number): number => linear(parseInt(color.slice(start, start + 2), 16) / 255);

const luminance = (color: string): number => 0.2126 * channelAt(color, 1) + 0.7152 * channelAt(color, 3) + 0.0722 * channelAt(color, 5);

export const themeNamed = (name: string) => THEMES.find((theme) => theme.name === name);

export const presetOf = ({ background, accent }: Theme): string => THEMES.find((theme) => theme.background === background && theme.accent === accent)?.name ?? '';

export const isDark = ({ background }: Theme): boolean => luminance(background) < DARK_LUMINANCE;
