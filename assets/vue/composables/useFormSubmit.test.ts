import { describe, expect, it, vi } from 'vitest';
import { useFormSubmit } from './useFormSubmit.js';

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
});
