import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useToast } from './useToast.js';
import { useMutation } from './useMutation.js';

const { toasts } = useToast();

describe('useMutation', () => {
    beforeEach(() => toasts.splice(0));

    it('runs the action, toasts the success and reloads', async () => {
        const reload = vi.fn();
        const done = await useMutation({ reload }).run(async () => 'ok', 'Saved');
        expect(done).toBe(true);
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['success', 'Saved']]);
        expect(reload).toHaveBeenCalledOnce();
    });

    it('builds the success message from the action result', async () => {
        await useMutation().run(async () => 3, (count) => `${count} done`);
        expect(toasts[0].message).toBe('3 done');
    });

    it('toasts the error message and neither reloads nor reports success when the action throws', async () => {
        const reload = vi.fn();
        const done = await useMutation({ reload }).run(async () => { throw new Error('Refused'); }, 'Saved');
        expect(done).toBe(false);
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['error', 'Refused']]);
        expect(reload).not.toHaveBeenCalled();
    });

    it('stays silent without a success message', async () => {
        expect(await useMutation().run(async () => {})).toBe(true);
        expect(toasts).toEqual([]);
    });
});
