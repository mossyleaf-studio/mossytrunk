import { beforeEach, describe, expect, it, vi } from 'vitest';

const put = vi.fn();
const session = { textContent: '' };

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({ put }) }));

const { THEMES, useTheme } = await import('./useTheme.ts');

const properties = new Map<string, string>();
vi.stubGlobal('document', {
    documentElement: { style: { setProperty: (name: string, value: string) => properties.set(name, value) } },
    getElementById: () => session,
});

const [moss, terracotta, fjord] = THEMES;

beforeEach(() => {
    put.mockReset();
    properties.clear();
    session.textContent = JSON.stringify({ theme: { background: moss.background, accent: moss.accent } });
});

describe('useTheme', () => {
    it('keeps the chosen theme once saved', async () => {
        put.mockResolvedValue(undefined);

        await useTheme().choose(terracotta);

        expect(put).toHaveBeenCalledWith('/api/me/theme', { background: terracotta.background, accent: terracotta.accent });
        expect(properties.get('--theme-accent')).toBe(terracotta.accent);
    });

    it('gives the chosen theme to a page restored after Back', async () => {
        put.mockResolvedValue(undefined);

        await useTheme().choose(terracotta);

        expect(useTheme().saved).toEqual({ background: terracotta.background, accent: terracotta.accent });
    });

    it('goes back to the session theme and rethrows when the first save fails', async () => {
        put.mockRejectedValue(new Error('down'));

        await expect(useTheme().choose(terracotta)).rejects.toThrow('down');

        expect(properties.get('--theme-accent')).toBe(moss.accent);
    });

    it('goes back to the last saved theme when a later save fails', async () => {
        const { choose } = useTheme();
        put.mockResolvedValueOnce(undefined).mockRejectedValueOnce(new Error('down'));

        await choose(terracotta);
        await expect(choose(fjord)).rejects.toThrow('down');

        expect(properties.get('--theme-accent')).toBe(terracotta.accent);
    });
});
