import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { resetToastsForTests, useToast } from './useToast.ts';
import { useMutation, useMutationBusy } from './useMutation.ts';
import { ApiError } from '../infrastructure/http.ts';

vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

const { toasts } = useToast();

describe('useMutation', () => {
    beforeEach(resetToastsForTests);

    it('runs the action, toasts the success and reloads', async () => {
        const reload = vi.fn();
        const done = await useMutation({ reload }).run(async () => 'ok', 'Saved');
        expect(done).toBe(true);
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['success', 'Saved']]);
        expect(reload).toHaveBeenCalledOnce();
    });

    it('builds the success message from the action result', async () => {
        await useMutation().run(async () => 3, (count) => `${count} done`);
        expect(toasts[0]?.message).toBe('3 done');
    });

    it('toasts the error message and neither reloads nor reports success when the action throws', async () => {
        const reload = vi.fn();
        const done = await useMutation({ reload }).run(async () => { throw new Error('Refused'); }, 'Saved');
        expect(done).toBe(false);
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['error', 'Refused']]);
        expect(reload).not.toHaveBeenCalled();
    });

    it('toasts the sign-in link when the session expired on a write', async () => {
        await useMutation().run(async () => { throw new ApiError('', 401, [], 'sessionExpired'); });
        expect(toasts[0]).toMatchObject({ type: 'error', message: 'common.sessionExpired', link: { href: '/login', label: 'common.signIn' } });
    });

    it('hands the undo to the success toast', async () => {
        const undo = vi.fn();
        await useMutation().run(async () => {}, 'Archived', { undo });
        expect(toasts[0]?.action?.run).toBe(undo);
    });

    it('stays silent without a success message', async () => {
        expect(await useMutation().run(async () => {})).toBe(true);
        expect(toasts).toEqual([]);
    });

    it('ignores a run started while another is pending and exposes busy', async () => {
        const mutation = useMutation();
        const action = vi.fn(async () => {});
        const first = mutation.run(action, 'Saved');
        expect(mutation.busy.value).toBe(true);
        expect(await mutation.run(action, 'Saved')).toBe(false);
        expect(await first).toBe(true);
        expect(action).toHaveBeenCalledOnce();
        expect(mutation.busy.value).toBe(false);
        expect(toasts).toHaveLength(1);
    });

    it('accepts a new run once the failed one is over', async () => {
        const mutation = useMutation();
        expect(await mutation.run(async () => { throw new Error('Refused'); })).toBe(false);
        expect(mutation.busy.value).toBe(false);
        expect(await mutation.run(async () => {})).toBe(true);
    });

    it('reports success and warns that the list is stale when the reload fails after the write', async () => {
        const reload = vi.fn(async () => { throw new Error('Offline'); });
        expect(await useMutation({ reload }).run(async () => {}, 'Saved')).toBe(true);
        expect(toasts.map((toast) => [toast.type, toast.message])).toEqual([['success', 'Saved'], ['warning', 'common.savedNotRefreshed']]);
    });

    it('hands its busy flag to the components below and defaults to idle elsewhere', async () => {
        const Child = { setup: () => { const busy = useMutationBusy(); return () => h('i', String(busy.value)); } };
        const Page = { setup: () => { void useMutation().run(() => new Promise(() => {})); return () => h(Child); } };
        expect(await renderToString(createSSRApp(Page))).toBe('<i>true</i>');
        const probe = { setup: () => { const busy = useMutationBusy(); return () => h('i', String(busy.value)); } };
        expect(await renderToString(createSSRApp(probe))).toBe('<i>false</i>');
    });
});
