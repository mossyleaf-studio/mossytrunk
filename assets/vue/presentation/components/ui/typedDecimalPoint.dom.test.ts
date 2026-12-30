import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick, type Component } from 'vue';
import { present } from '../../../domain/present.ts';
import BaseMoneyField from './BaseMoneyField.vue';
import BaseNumberField from './BaseNumberField.vue';
import { enteredText } from './typedDecimalPoint.ts';

const locale = vi.hoisted(() => ({ current: 'fr-FR' }));
vi.mock('../../../i18n/locale.ts', () => ({ intlLocale: () => locale.current }));
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }));

async function field(Field: Component) {
    const saved: unknown[] = [];
    const heard = vi.fn();
    const host = document.body.appendChild(document.createElement('div'));
    createApp(() => h('div', { onInput: heard }, [h(Field, { step: 0.01, 'onUpdate:modelValue': (value: unknown) => { saved.push(value); } })])).mount(host);
    await new Promise((resolve) => { setTimeout(resolve, 5); });
    const input = present(host.getElementsByTagName('input')[0]);
    const enter = (data: string, inputType = 'insertText') => {
        if (!input.dispatchEvent(new InputEvent('beforeinput', { data, inputType, cancelable: true }))) return;
        input.setRangeText(data, input.selectionStart ?? 0, input.selectionEnd ?? 0, 'end');
        input.dispatchEvent(new InputEvent('input', { bubbles: true }));
    };
    const type = (text: string) => { for (const key of text) enter(key); };

    return { input, saved, heard, enter, type, leave: async () => { input.dispatchEvent(new FocusEvent('blur')); await nextTick(); } };
}

beforeEach(() => { document.body.innerHTML = ''; });

describe.each([['BaseMoneyField', BaseMoneyField, 1250], ['BaseNumberField', BaseNumberField, 12.5]])('%s in French', (_name, Field, expected) => {
    beforeEach(() => { locale.current = 'fr-FR'; });

    it.each(['12.50', '12,50', '12.5.', '12.a5'])('reads %s typed key by key', async (text) => {
        const { saved, type, leave } = await field(Field);
        type(text);
        await leave();

        expect(saved.at(-1)).toBe(expected);
    });

    it('reads a pasted dot and tells the listeners', async () => {
        const { saved, heard, enter, leave } = await field(Field);
        enter('12.50', 'insertFromPaste');

        expect(heard).toHaveBeenCalled();
        await leave();
        expect(saved.at(-1)).toBe(expected);
    });
});

describe('in English', () => {
    beforeEach(() => { locale.current = 'en-GB'; });

    it.each([['12.50', 1250], ['12,50', 1250], ['1,5', 150], ['0,925', 93], ['1,250', 125000], ['1,250.50', 125050], ['12.50,', 1250], ['1,250,', 125000], ['1,250,75', 125075]])('reads %s', async (text, cents) => {
        const { saved, type, leave } = await field(BaseMoneyField);
        type(text);
        await leave();

        expect(saved.at(-1)).toBe(cents);
    });

    it('reads a non-grouping comma before the form is submitted with Enter', async () => {
        const { input, saved, type } = await field(BaseNumberField);
        type('1,5');
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();

        expect(saved.at(-1)).toBe(1.5);
    });

    it('reads a non-grouping comma before an arrow key steps the value', async () => {
        const { input, saved, type } = await field(BaseMoneyField);
        type('12,50');
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        await nextTick();

        expect(saved.at(-1)).toBe(1249);
    });

    it('reads a non-grouping comma before a stepper button steps the value', async () => {
        const { input, saved, type } = await field(BaseNumberField);
        type('1,5');
        present(input.parentElement?.querySelector('.number-field__step:not(.number-field__step--decrement)')).dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, button: 0 }));
        window.dispatchEvent(new PointerEvent('pointerup'));
        await nextTick();

        expect(saved.at(-1)).toBe(1.51);
    });

    it('keeps the thousands comma of a value the field shows', async () => {
        const { input, type, leave } = await field(BaseMoneyField);
        type('1250');
        await leave();
        input.setSelectionRange(3, 3);
        type('0');

        expect(enteredText(input)).toBe(input.value);
    });
});
