import { describe, expect, it, vi } from 'vitest';
import { useFormSubmit } from './useFormSubmit.ts';
import { useToast, resetToastsForTests } from '../../application/useToast.ts';

vi.mock('../../application/describeError.ts', () => ({ describeError: ({ message, link }: Error & { link?: unknown }) => ({ message, link }) }));

describe('useFormSubmit on a list of values', () => {
    it('puts the refused items under the field of the list, once', async () => {
        const { errors, run } = useFormSubmit();
        const fieldErrors = { 'variants[0]': 'Trop long.', 'variants[2]': 'Trop long.', 'usualPrices[10]': 'Prix', 'lines[0].quantity': 'Trop' };

        await run(() => Promise.reject(Object.assign(new Error('refused'), { fieldErrors })));

        expect(errors.value).toEqual({ variants: 'Trop long.', 'usualPrices[10]': 'Prix', 'lines[0].quantity': 'Trop' });
    });
});

describe('useFormSubmit', () => {
    it('sends one request when run twice in a row and exposes saving', async () => {
        const form = useFormSubmit();
        const action = vi.fn(async () => {});
        const first = form.run(action);
        expect(form.saving.value).toBe(true);
        expect(await form.run(action)).toBe(false);
        expect(await first).toBe(true);
        expect(action).toHaveBeenCalledOnce();
        expect(form.saving.value).toBe(false);
    });

    it('keeps the errors of the running call when a second one is ignored', async () => {
        const form = useFormSubmit();
        const first = form.run(async () => { throw new Error('Refused'); });
        await form.run(async () => {});
        await first;
        expect(form.errors.value).toEqual({ form: 'Refused' });
    });

    it('accepts a new run once the previous one settled', async () => {
        const form = useFormSubmit();
        expect(await form.run(async () => { throw new Error('Refused'); })).toBe(false);
        expect(form.errors.value).toEqual({ form: 'Refused' });
        expect(await form.run(async () => {})).toBe(true);
        expect(form.errors.value).toEqual({});
    });

    it('keeps the message inline and toasts the sign-in link when the error carries one', async () => {
        resetToastsForTests();
        const form = useFormSubmit();
        const link = { href: '/login', label: 'Sign in' };
        const expired = Object.assign(new Error('Session expired'), { link });

        expect(await form.run(async () => { throw expired; })).toBe(false);

        expect(form.errors.value).toEqual({ form: 'Session expired' });
        expect(useToast().toasts).toMatchObject([{ type: 'error', message: 'Session expired', link }]);
    });

    it('toasts nothing for an error without a link', async () => {
        resetToastsForTests();
        await useFormSubmit().run(async () => { throw new Error('Refused'); });
        expect(useToast().toasts).toEqual([]);
    });
});
