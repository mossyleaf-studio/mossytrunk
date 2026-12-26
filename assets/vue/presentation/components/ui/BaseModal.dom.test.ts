import { defineComponent, h, reactive, ref, type Component } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { resetToastsForTests, useToast } from '../../../application/useToast.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import BaseDatePicker from './BaseDatePicker.vue';
import BaseMoneyField from './BaseMoneyField.vue';
import BaseNumberField from './BaseNumberField.vue';
import { focus, popIn, pressEscape, question, settle, unmountModal } from './modalHarness.ts';
import { present } from '../../../domain/present.ts';
import { find, found } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

afterEach(unmountModal);

async function mount(Field: Component, initial: unknown) {
    const form = reactive<{ value: unknown }>({ value: initial });
    const Form = defineComponent(() => {
        useFormDirty(ref(false), () => form);
        return () => h(Field, { modelValue: form.value, 'onUpdate:modelValue': (value: unknown) => { form.value = value; } });
    });
    const open = await popIn(() => h(Form));
    const input = focus('[role="spinbutton"]');
    return { open, form, input };
}

const type = (field: HTMLElement, text: string) => {
    const input = found(field, HTMLInputElement);
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
};

describe.each([
    ['BaseMoneyField', BaseMoneyField, 1250, '4,5', 450],
    ['BaseNumberField', BaseNumberField, 3, '7', 7],
])('BaseModal with a %s', (_name, Field, stored, typed, saved) => {
    it('asks before dropping what is typed in the focused field', async () => {
        const { open, form, input } = await mount(Field, stored);
        type(input, typed);

        await pressEscape(input);

        expect(question()?.textContent).toContain('Abandonner la saisie ?');
        expect(open.value).toBe(true);
        expect(form.value).toBe(saved);
    });

    it.each([['a stored value', stored], ['no value', null]])('closes at once when untouched with %s', async (_case, initial) => {
        const { open, input } = await mount(Field, initial);

        await pressEscape(input);

        expect(question()).toBeNull();
        expect(open.value).toBe(false);
    });

    it('returns from the discard question with the input intact', async () => {
        const { open, form, input } = await mount(Field, stored);
        type(input, typed);
        await pressEscape(input);

        await pressEscape(find('[role="alertdialog"] button'));

        expect(question()).toBeNull();
        expect(open.value).toBe(true);
        expect(form.value).toBe(saved);
    });
});

describe('BaseModal with a focused date segment', () => {
    it('asks before dropping a changed date', async () => {
        const { open, form, input } = await mount(BaseDatePicker, '2026-12-24');
        form.value = '2026-12-25';
        await settle();

        await pressEscape(input);

        expect(question()?.textContent).toContain('Abandonner la saisie ?');
        expect(open.value).toBe(true);
    });
});

describe('BaseModal once the session has expired', () => {
    const link = { href: '/login', label: 'Se connecter' };
    const offered = () => document.querySelector('[role="dialog"] a');

    afterEach(resetToastsForTests);

    it('offers to sign in from the pop-in only for a refusal met while it is open', async () => {
        const toast = useToast();
        toast.error('Session expirée', link);
        await popIn(() => h('button', 'Enregistrer'));
        toast.error('Refusé');
        await settle();
        expect(offered()).toBeNull();

        toast.error('Session expirée', link);
        await settle();

        expect([offered()?.textContent, offered()?.getAttribute('href'), found(offered(), HTMLAnchorElement).target]).toEqual(['Se connecter', '/login', '_blank']);
    });

    it('keeps the focus on a control of the pop-in when the message goes while the link has it', async () => {
        const toast = useToast();
        await popIn(() => h('button', 'Enregistrer'));
        toast.error('Session expirée', link);
        await settle();
        find('[role="dialog"] a').focus();

        toast.dismiss(present(toast.toasts.at(-1)).id);
        await settle();

        expect(document.activeElement?.textContent).toBe('Enregistrer');
    });
});
