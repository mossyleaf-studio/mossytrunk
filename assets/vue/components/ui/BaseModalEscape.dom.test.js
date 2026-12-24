import { defineComponent, h, ref } from 'vue';
import { X } from '@lucide/vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { anyFormDirty } from '../../composables/dirtyForms.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import CategoryVariantsEditor from '../products/CategoryVariantsEditor.vue';
import VariantsInput from '../products/VariantsInput.vue';
import BaseColorPicker from './BaseColorPicker.vue';
import BaseCombobox from './BaseCombobox.vue';
import BaseDatePicker from './BaseDatePicker.vue';
import BaseDateRangePicker from './BaseDateRangePicker.vue';
import BaseModal from './BaseModal.vue';
import BaseSelect from './BaseSelect.vue';
import CreatableSelect from './CreatableSelect.vue';
import IconButton from './IconButton.vue';
import MultiSelectFilter from './MultiSelectFilter.vue';
import RowActions from './RowActions.vue';
import { focus, popIn, pressEscape, question, settle, unmountModal } from './modalHarness.js';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

afterEach(unmountModal);

const act = (run) => async (element) => {
    run(element);
    await settle();
    await settle();
};
const press = (key) => act((element) => element.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true })));
const click = act((element) => element.click());
const hover = act(() => document.querySelector('[aria-label="Retirer"]').dispatchEvent(new PointerEvent('pointermove', { bubbles: true, pointerType: 'mouse' })));

const type = (input, value) => {
    input.value = value;
    input.dispatchEvent(new Event('input'));
};

const options = [{ value: 'a', label: 'Print' }, { value: 'b', label: 'Sticker' }];
const datePicker = () => h(BaseDatePicker, { modelValue: '2026-12-24' });
const dateRange = () => h(BaseDateRangePicker, { start: '2026-12-24', end: '2026-12-26' });
const calendarButton = '[aria-label="Ouvrir le calendrier"]';

const Nested = defineComponent(() => {
    const open = ref(false);
    return () => [
        h('button', { type: 'button', class: 'nested', onClick: () => { open.value = true; } }),
        h(BaseModal, { title: 'Détail', stacked: true, open: open.value, 'onUpdate:open': (value) => { open.value = value; } }),
    ];
});

const LAYERS = [
    ['a select list', () => h(BaseSelect, { options, modelValue: 'a' }), '.select', press('Enter'), '[role="listbox"]'],
    ['a combobox list', () => h(BaseCombobox, { options, modelValue: 'a' }), '.combobox__input', press('ArrowDown'), '[role="listbox"]'],
    ['a date calendar', datePicker, calendarButton, click, '.date-picker__content'],
    ['a date range calendar', dateRange, calendarButton, click, '.date-picker__content'],
    ['a menu', () => h(RowActions, { name: 'Poster', items: [{ label: 'Modifier', run: () => {} }] }), '[aria-haspopup="menu"]', press('Enter'), '[role="menu"]'],
    ['a popover', () => h(MultiSelectFilter, { label: 'Type', allLabel: 'Tous', resultLabel: '2', options, modelValue: [] }), '.multi-select__trigger', click, '.multi-select__content'],
    ['a colour picker', () => h(BaseColorPicker, { label: 'Couleur', modelValue: '#336699' }), '.color-picker', click, '.color-picker__content'],
    ['a tooltip', () => [h('input', { class: 'beside' }), h(IconButton, { icon: X, label: 'Retirer' })], '.beside', hover, '.icon-button__tooltip'],
    ['a tooltip over a date segment', () => [datePicker(), h(IconButton, { icon: X, label: 'Retirer' })], '.date-picker__segment', hover, '.icon-button__tooltip'],
    ['a nested pop-in', () => h(Nested), '.nested', click, '.modal--stacked'],
];

const FIELDS = [
    ...LAYERS.map(([name, content, field]) => [`the field of ${name}`, content, field]),
    ['a date segment', datePicker, '.date-picker__segment'],
    ['a date range segment', dateRange, '.date-picker__segment'],
    ['a field of its own that keeps Escape', () => h('input', { class: 'own', onKeydown: (event) => event.preventDefault() }), '.own'],
];

const creatable = () => h(CreatableSelect, { options, create: async () => ({ id: 'c' }), label: 'Fournisseur', placeholder: 'Choisir', createLabel: 'Nouveau', nameLabel: 'Nom' });
const renamable = () => h(CategoryVariantsEditor, { modelValue: ['A5', 'A6'], rename: async () => {} });

describe('Escape in a BaseModal', () => {
    it.each(LAYERS)('closes %s first, then the pop-in', async (_name, content, field, reveal, layer) => {
        const open = await popIn(content);
        const opener = focus(field);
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

    it.each([
        ['a new name', creatable, '.creatable-select__pick > .icon-button', '.creatable-select__create input'],
        ['a new name, from its buttons', creatable, '.creatable-select__pick > .icon-button', '.creatable-select__create .button'],
        ['a rename', renamable, '[aria-label="Renommer A6"]', '.category-variants__rename'],
        ['a refused rename, from its confirm button', renamable, '[aria-label="Renommer A6"]', '.category-variants__rename ~ .icon-button', 'A5'],
        ['a refused rename, from its cancel button', renamable, '[aria-label="Renommer A6"]', '[aria-label="Annuler"]', 'A5'],
    ])('cancels %s and keeps the pop-in open', async (_name, content, opener, focused, taken) => {
        const open = await popIn(content);
        await click(focus(opener));
        if (taken) type(document.querySelector('.category-variants__rename'), taken);

        await pressEscape(focus(focused));

        expect(document.querySelector(focused)).toBeNull();
        expect(open.value).toBe(true);
        expect(document.activeElement).toBe(document.querySelector(opener));
    });

    it('adds the text typed in the variants field before asking to drop it', async () => {
        const variants = ref([]);
        const Form = defineComponent(() => {
            useFormDirty(ref(false), () => variants.value);
            return () => h(VariantsInput, { modelValue: variants.value, 'onUpdate:modelValue': (labels) => { variants.value = labels; } });
        });
        const open = await popIn(() => h(Form));
        const field = focus('.variants-input__field');
        type(field, 'A3');

        await pressEscape(field);

        expect(variants.value).toEqual(['A3']);
        expect(question()).not.toBeNull();
        expect(open.value).toBe(true);
    });

    it('closes a list with no option opened by the pointer, and leaves the focus on its field', async () => {
        const open = await popIn(() => [h('button', { type: 'button', class: 'before' }), h(BaseSelect, { options: [] })]);
        focus('.before');
        const field = document.querySelector('.select');
        field.hasPointerCapture = () => false;
        await act((element) => element.dispatchEvent(new PointerEvent('pointerdown', { button: 0, bubbles: true, cancelable: true, pointerType: 'mouse' })))(field);
        expect(document.querySelector('[role="listbox"]')).not.toBeNull();

        await pressEscape();

        expect(document.querySelector('[role="listbox"]')).toBeNull();
        expect(open.value).toBe(true);
        expect(document.activeElement).toBe(field);
    });
});

const variantsInput = (initial = []) => {
    const variants = ref(initial);
    const Form = defineComponent(() => {
        useFormDirty(ref(false), () => variants.value);
        return () => h(VariantsInput, { modelValue: variants.value, 'onUpdate:modelValue': (labels) => { variants.value = labels; } });
    });
    return () => h(Form);
};
const categoryVariants = () => h(CategoryVariantsEditor, { modelValue: [], rename: async () => {} });
const pressBeside = act(() => document.querySelector('.modal').dispatchEvent(new PointerEvent('pointerdown', { button: 0, bubbles: true, cancelable: true, pointerType: 'mouse' })));
const cross = () => click(document.querySelector('.modal__close'));

describe.each([
    ['a variants input', () => variantsInput(), '.variants-input__field'],
    ['the category variants field', () => categoryVariants, '.category-variants__new input'],
])('BaseModal with text typed in %s', (_name, make, selector) => {
    const typed = async (value) => {
        const open = await popIn(make());
        const field = focus(selector);
        type(field, value);
        await settle();
        return { open, field };
    };

    it.each([['Escape', (field) => pressEscape(field)], ['its cross', cross]])('asks before %s drops it', async (_way, close) => {
        const { open, field } = await typed('Holo');

        await close(field);

        expect(question()?.textContent).toContain('Abandonner la saisie ?');
        expect(open.value).toBe(true);
        expect(anyFormDirty()).toBe(true);
    });

    it('stays open on a press beside it', async () => {
        const { open } = await typed('Holo');

        await pressBeside();

        expect(open.value).toBe(true);
        expect(question()).toBeNull();
    });

    it.each([['only spaces', '   '], ['text then erased', '']])('closes at once with %s', async (_case, value) => {
        const { open, field } = await typed('Holo');
        type(field, value);
        await settle();

        await pressEscape(field);

        expect(question()).toBeNull();
        expect(open.value).toBe(false);
        expect(anyFormDirty()).toBe(false);
    });
});

describe('BaseModal with a variant the input refuses', () => {
    it('counts it as typed', async () => {
        const open = await popIn(variantsInput(['A3']));
        const field = focus('.variants-input__field');
        type(field, 'A3');
        await settle();

        await pressEscape(field);

        expect(question()).not.toBeNull();
        expect(open.value).toBe(true);
    });
});
