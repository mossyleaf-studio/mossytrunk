import { defineComponent, h, ref, type VNodeChild } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import CategoryVariantsEditor from '../products/CategoryVariantsEditor.vue';
import VariantsInput from '../products/VariantsInput.vue';
import BaseSelect from './BaseSelect.vue';
import CreatableSelect from './CreatableSelect.vue';
import { focus, popIn, pressEscape, question, unmountModal } from './modalHarness.ts';
import { field, find, found } from '../../domHarness.ts';
import { FIELDS, LAYERS, act, click, options } from './escapeLayersHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

afterEach(unmountModal);

const type = (input: HTMLInputElement | HTMLTextAreaElement, value: string) => {
    input.value = value;
    input.dispatchEvent(new Event('input'));
};

const creatable = () => h(CreatableSelect, { options, create: async () => ({ id: 'c' }), label: 'Fournisseur', placeholder: 'Choisir', createLabel: 'Nouveau', nameLabel: 'Nom' });
const renamable = () => h(CategoryVariantsEditor, { modelValue: ['A5', 'A6'], rename: async () => {} });

describe('Escape in a BaseModal', () => {
    it.each(LAYERS)('closes %s first, then the pop-in', async (_name, content, selector, reveal, layer) => {
        const open = await popIn(content);
        const opener = focus(selector);
        await reveal(opener);
        expect(document.querySelector(layer)).not.toBeNull();

        await pressEscape();

        expect(document.querySelector(layer)).toBeNull();
        expect(open.value).toBe(true);
        expect(document.activeElement).toBe(opener);

        await pressEscape();

        expect(open.value).toBe(false);
    });

    it.each(FIELDS)('closes the pop-in from %s with nothing open', async (_name, content, field) => {
        const open = await popIn(content);

        await pressEscape(focus(field));

        expect(question()).toBeNull();
        expect(open.value).toBe(false);
    });

    it.each<[string, () => VNodeChild, string, string, string?]>([
        ['a new name', creatable, '.creatable-select__pick > .icon-button', '.creatable-select__create input'],
        ['a new name, from its buttons', creatable, '.creatable-select__pick > .icon-button', '.creatable-select__create .button'],
        ['a rename', renamable, '[aria-label="Renommer A6"]', '.category-variants__rename'],
        ['a refused rename, from its confirm button', renamable, '[aria-label="Renommer A6"]', '.category-variants__rename ~ .icon-button', 'A5'],
        ['a refused rename, from its cancel button', renamable, '[aria-label="Renommer A6"]', '[aria-label="Annuler"]', 'A5'],
    ])('cancels %s and keeps the pop-in open', async (_name, content, opener, focused, taken) => {
        const open = await popIn(content);
        await click(focus(opener));
        if (taken) type(field('.category-variants__rename'), taken);

        await pressEscape(focus(focused));

        expect(document.querySelector(focused)).toBeNull();
        expect(open.value).toBe(true);
        expect(document.activeElement).toBe(document.querySelector(opener));
    });

    it('adds the text typed in the variants field before asking to drop it', async () => {
        const variants = ref<string[]>([]);
        const Form = defineComponent(() => {
            useFormDirty(ref(false), () => variants.value);
            return () => h(VariantsInput, { modelValue: variants.value, 'onUpdate:modelValue': (labels: string[]) => { variants.value = labels; } });
        });
        const open = await popIn(() => h(Form));
        const input = focus('.variants-input__field');
        type(found(input, HTMLInputElement), 'A3');

        await pressEscape(input);

        expect(variants.value).toEqual(['A3']);
        expect(question()).not.toBeNull();
        expect(open.value).toBe(true);
    });

    it('closes a list with no option opened by the pointer, and leaves the focus on its field', async () => {
        const open = await popIn(() => [h('button', { type: 'button', class: 'before' }), h(BaseSelect, { options: [] })]);
        focus('.before');
        const field = find('.select');
        field.hasPointerCapture = () => false;
        await act((element) => element.dispatchEvent(new PointerEvent('pointerdown', { button: 0, bubbles: true, cancelable: true, pointerType: 'mouse' })))(field);
        expect(document.querySelector('[role="listbox"]')).not.toBeNull();

        await pressEscape();

        expect(document.querySelector('[role="listbox"]')).toBeNull();
        expect(open.value).toBe(true);
        expect(document.activeElement).toBe(field);
    });
});
