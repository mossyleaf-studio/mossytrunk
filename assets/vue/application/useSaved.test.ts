import { beforeEach, describe, expect, it, vi } from 'vitest';
import { resetToastsForTests, useToast } from './useToast.ts';
import { useSaved } from './useSaved.ts';

vi.mock('../i18n/index.ts', () => ({ t: (key: string) => key }));

const { toasts } = useToast();

describe('useSaved', () => {
    beforeEach(resetToastsForTests);

    it('toasts the success then reloads', async () => {
        const calls: string[] = [];
        const reload = vi.fn(async () => { calls.push(`reload after ${toasts.length} toast`); });
        await useSaved({ reload })('Saved');
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['success', 'Saved']]);
        expect(calls).toEqual(['reload after 1 toast']);
    });

    it('reloads with the one given to the call instead of the default', async () => {
        const reload = vi.fn();
        const other = vi.fn();
        await useSaved({ reload })('Saved', other);
        expect(other).toHaveBeenCalledOnce();
        expect(reload).not.toHaveBeenCalled();
    });

    it('only toasts without a reload', async () => {
        await useSaved()('Saved');
        await useSaved({ reload: vi.fn() })('Saved', null);
        expect(toasts).toHaveLength(2);
    });

    it('warns that the list is stale instead of failing when the reload fails', async () => {
        const reload = vi.fn(async () => { throw new Error('Offline'); });
        await useSaved({ reload })('Saved');
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['success', 'Saved'], ['warning', 'common.savedNotRefreshed']]);
    });
});
