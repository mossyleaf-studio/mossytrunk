export interface Theme {
    background: string;
    accent: string;
}

export const THEMES = [
    { name: 'moss', background: '#f5f5f3', accent: '#5b7f3a' },
    { name: 'terracotta', background: '#f7f2ec', accent: '#b0532c' },
    { name: 'fjord', background: '#eef2f5', accent: '#2f6a8f' },
    { name: 'plum', background: '#f6f2f6', accent: '#7a4d84' },
    { name: 'night', background: '#1d201b', accent: '#93bb6c' },
];

const DARK_LUMINANCE = 0.24;

const linear = (channel: number): number => (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);

function luminance(color: string): number {
    const [red, green, blue] = [1, 3, 5].map((start) => linear(parseInt(color.slice(start, start + 2), 16) / 255));

    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

export const themeNamed = (name: string) => THEMES.find((theme) => theme.name === name);

export const presetOf = ({ background, accent }: Theme): string => THEMES.find((theme) => theme.background === background && theme.accent === accent)?.name ?? '';

export const isDark = ({ background }: Theme): boolean => luminance(background) < DARK_LUMINANCE;
