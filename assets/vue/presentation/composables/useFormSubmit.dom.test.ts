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
