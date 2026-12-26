import { nextTick } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useFormSubmit } from './useFormSubmit.ts';

vi.mock('../../i18n/index.ts', () => ({ t: (key: string) => key }));

afterEach(() => { document.body.innerHTML = ''; });

describe('useFormSubmit', () => {
    it('gives focus back to the submit button once a refused save unlocks the form', async () => {
        document.body.innerHTML = '<fieldset><button id="save">Enregistrer</button></fieldset>';
        const fieldset = document.querySelector('fieldset') as HTMLFieldSetElement;
        const save = document.getElementById('save') as HTMLButtonElement;
        save.focus();

        await useFormSubmit().run(async () => {
            fieldset.disabled = true;
            save.blur();
            void nextTick(() => { fieldset.disabled = false; });
            throw new Error('Refused');
        });
        await nextTick();

        expect(document.activeElement).toBe(save);
    });
});

describe('the saved flag of useFormSubmit', () => {
    afterEach(() => { vi.useRealTimers(); });

    it('stays 1.5 s after a success, from the latest one', async () => {
        vi.useFakeTimers();
        const { saved, run } = useFormSubmit();

        await run(() => {});
        vi.advanceTimersByTime(1000);
        await run(() => {});
        vi.advanceTimersByTime(1499);
        expect(saved.value).toBe(true);
        vi.advanceTimersByTime(1);

        expect(saved.value).toBe(false);
    });

    it('is dropped by a refusal that follows a success', async () => {
        const { saved, run } = useFormSubmit();
        await run(() => {});

        await run(() => { throw new Error('Refused'); });

        expect(saved.value).toBe(false);
    });
});
