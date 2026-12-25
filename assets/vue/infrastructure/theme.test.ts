import { beforeEach, describe, expect, it, vi } from 'vitest';
import 'vue';
import { THEMES } from '../domain/theme.ts';

const put = vi.fn();
let element: { textContent: string };

vi.mock('./useApi.ts', () => ({ useApi: () => ({ put }) }));
vi.stubGlobal('document', { getElementById: () => element });

const colours = ({ background, accent }: { background: string; accent: string }) => ({ background, accent });
const [moss, terracotta, fjord] = THEMES.map(colours);
const page = (theme: unknown) => ({ textContent: JSON.stringify({ theme }) });

const load = async () => {
    vi.resetModules();
    const module = await import('./theme.ts');
    module.readSavedTheme();
    return module;
};

beforeEach(() => {
    put.mockReset();
    element = page(terracotta);
});

describe('saved theme', () => {
    it('is the one of the session, or the default one', async () => {
        expect((await load()).savedTheme.value).toEqual(terracotta);
        element = page(null);

        expect(colours((await load()).savedTheme.value)).toEqual(moss);
    });

    it('is sent, written into the session and kept over an older page', async () => {
        const { savedTheme, saveTheme, readSavedTheme } = await load();
        put.mockResolvedValue(undefined);

        await saveTheme(fjord);

        expect(put).toHaveBeenCalledWith('/api/me/theme', fjord);
        expect(JSON.parse(element.textContent).theme).toEqual(fjord);
        element = page(terracotta);
        readSavedTheme();
        expect(savedTheme.value).toEqual(fjord);
    });

    it('stays when the save fails', async () => {
        const { savedTheme, saveTheme } = await load();
        put.mockRejectedValue(new Error('down'));

        await expect(saveTheme(fjord)).rejects.toThrow('down');

        expect(savedTheme.value).toEqual(terracotta);
    });
});
