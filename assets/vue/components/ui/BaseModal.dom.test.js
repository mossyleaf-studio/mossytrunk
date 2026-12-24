import { createApp, defineComponent, h, nextTick, reactive, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import common from '../../i18n/fr/common.json';
import ui from '../../i18n/fr/ui.json';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import BaseDatePicker from './BaseDatePicker.vue';
import BaseModal from './BaseModal.vue';
import BaseMoneyField from './BaseMoneyField.vue';
import BaseNumberField from './BaseNumberField.vue';

let app;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const settle = async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
    await nextTick();
};

async function mount(Field, initial) {
    document.body.dataset.locale = 'fr';
    const host = document.createElement('div');
    document.body.append(host);
    const open = ref(true);
    const form = reactive({ value: initial });
    const Form = defineComponent(() => {
        useFormDirty(ref(false), () => form);
        return () => h(Field, { modelValue: form.value, 'onUpdate:modelValue': (value) => { form.value = value; } });
    });
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, ui } } });
    app = createApp({
        render: () => h(BaseModal, { title: 'Prix', open: open.value, 'onUpdate:open': (value) => { open.value = value; } }, () => h(Form)),
    }).use(i18n);
    app.mount(host);
    await settle();
    const input = document.querySelector('[role="spinbutton"]');
    input.focus();
    return { open, form, input };
}

const type = (input, text) => {
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
};

const pressEscape = async (input) => {
    input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    await settle();
    await settle();
};

const question = () => document.querySelector('[role="alertdialog"]');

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
});

describe('BaseModal with a focused date segment', () => {
    it('closes at once when nothing changed', async () => {
        const { open, input } = await mount(BaseDatePicker, '2026-12-24');

        await pressEscape(input);

        expect(question()).toBeNull();
        expect(open.value).toBe(false);
    });

    it('asks before dropping a changed date', async () => {
        const { open, form, input } = await mount(BaseDatePicker, '2026-12-24');
        form.value = '2026-12-25';
        await settle();

        await pressEscape(input);

        expect(question()?.textContent).toContain('Abandonner la saisie ?');
        expect(open.value).toBe(true);
    });
});
