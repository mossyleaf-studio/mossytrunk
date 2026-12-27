import { beforeEach, describe, expect, it, vi } from 'vitest';
import 'vue';
import type { Theme } from '../domain/theme.ts';
import { coloursOf } from '../domain/themeHarness.ts';

const request = vi.fn();
let element: { textContent: string };

vi.mock('../infrastructure/http.ts', () => ({ request }));
vi.stubGlobal('document', { getElementById: () => element });

const [moss, terracotta, fjord, plum] = [coloursOf('moss'), coloursOf('terracotta'), coloursOf('fjord'), coloursOf('plum')];
const page = (theme: Theme) => ({ textContent: JSON.stringify({ theme }) });

let useTheme: typeof import('./useTheme.ts').useTheme;

const deferred = () => {
    let resolve!: () => void;
    let reject!: (error: Error) => void;
    const answer = new Promise<void>((done, fail) => {
        resolve = done;
        reject = fail;
    });
    request.mockImplementationOnce(() => answer);
    return { resolve: () => resolve(), reject: () => reject(new Error('down')) };
};

const started = () => {
    const theme = useTheme();
    theme.startPage();
    return theme;
};

beforeEach(async () => {
    request.mockReset();
    element = page(moss);
    vi.resetModules();
    ({ useTheme } = await import('./useTheme.ts'));
});

describe('useTheme', () => {
    it('shows a preview without saving it, drops it when a page mounts, and sends nothing for the saved one', () => {
        const { theme, preview, choose, startPage } = started();

        preview(terracotta);
        expect(theme.value).toEqual(terracotta);
        startPage();
        expect(choose(moss)).toBeNull();

        expect(theme.value).toEqual(moss);
        expect(request).not.toHaveBeenCalled();
    });

    it('brings back the theme saved last when a save fails', async () => {
        const { theme, choose } = started();
        request.mockRejectedValueOnce(new Error('down')).mockResolvedValueOnce(undefined).mockRejectedValueOnce(new Error('down'));

        await expect(choose(terracotta)).rejects.toThrow('down');
        expect(theme.value).toEqual(moss);
        await choose(terracotta);
        await expect(choose(fjord)).rejects.toThrow('down');

        expect(theme.value).toEqual(terracotta);
    });

    it('keeps a saved theme on a page carrying an older session', async () => {
        const { theme, choose, startPage } = started();
        request.mockResolvedValue(undefined);
        await choose(terracotta);

        element = page(moss);
        startPage();

        expect(theme.value).toEqual(terracotta);
    });

    it('shows the theme being saved on a page mounted meanwhile', async () => {
        const { theme, preview, choose, startPage } = started();
        const save = deferred();
        const saving = choose(terracotta);

        preview(fjord);
        startPage();

        expect(theme.value).toEqual(terracotta);
        save.reject();
        await expect(saving).rejects.toThrow('down');
        expect(theme.value).toEqual(moss);
    });

    it.each(['resolve', 'reject'] as const)('keeps a second choice when the first save ends by %s, even the theme saved before', async (end) => {
        const { theme, choose } = started();
        const first = deferred();
        const second = deferred();
        const firstSaving = choose(terracotta)?.catch(() => {});
        const secondSaving = choose(moss);

        first[end]();
        await firstSaving;
        expect(theme.value).toEqual(moss);
        second.resolve();
        await secondSaving;

        expect(theme.value).toEqual(moss);
        expect(request).toHaveBeenCalledTimes(2);
    });

    it('is not shown an older save while the same theme is chosen again', async () => {
        const { theme, choose } = started();
        const first = deferred();
        const second = deferred();
        deferred();
        const firstSaving = choose(terracotta);
        const secondSaving = choose(plum);
        void choose(terracotta);

        first.resolve();
        await firstSaving;
        second.resolve();
        await secondSaving;

        expect(theme.value).toEqual(terracotta);
    });

    it('ends a preview back on the colours being saved along with the save', async () => {
        const { theme, preview, choose } = started();
        const save = deferred();
        const saving = choose(terracotta);

        preview(fjord);
        preview(terracotta);
        expect(choose(terracotta)).toBeNull();
        save.reject();

        await expect(saving).rejects.toThrow('down');
        expect(theme.value).toEqual(moss);
    });

    it('keeps a preview made during a save', async () => {
        const { theme, preview, choose } = started();
        const save = deferred();
        const saving = choose(terracotta);

        preview(fjord);
        save.resolve();
        await saving;

        expect(theme.value).toEqual(fjord);
    });
});
