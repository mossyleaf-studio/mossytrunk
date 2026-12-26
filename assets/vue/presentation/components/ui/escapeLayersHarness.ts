import { defineComponent, h, ref, type VNodeChild } from 'vue';
import { X } from '@lucide/vue';
import BaseColorPicker from './BaseColorPicker.vue';
import BaseCombobox from './BaseCombobox.vue';
import BaseDatePicker from './BaseDatePicker.vue';
import BaseDateRangePicker from './BaseDateRangePicker.vue';
import BaseModal from './BaseModal.vue';
import BaseSelect from './BaseSelect.vue';
import IconButton from './IconButton.vue';
import MultiSelectFilter from './MultiSelectFilter.vue';
import RowActions from './RowActions.vue';
import { settle } from './modalHarness.ts';
import { find } from '../../domHarness.ts';

export const act = (run: (element: HTMLElement) => void) => async (element: HTMLElement) => {
    run(element);
    await settle();
    await settle();
};
const press = (key: string) => act((element) => element.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true })));
export const click = act((element) => element.click());
const hover = act(() => find('[aria-label="Retirer"]').dispatchEvent(new PointerEvent('pointermove', { bubbles: true, pointerType: 'mouse' })));

export const options = [{ value: 'a', label: 'Print' }, { value: 'b', label: 'Sticker' }];
const datePicker = () => h(BaseDatePicker, { modelValue: '2026-12-24' });
const dateRange = () => h(BaseDateRangePicker, { start: '2026-12-24', end: '2026-12-26' });
const calendarButton = '[aria-label="Ouvrir le calendrier"]';

const Nested = defineComponent(() => {
    const open = ref(false);
    return () => [
        h('button', { type: 'button', class: 'nested', onClick: () => { open.value = true; } }),
        h(BaseModal, { title: 'Détail', stacked: true, open: open.value, 'onUpdate:open': (value: boolean) => { open.value = value; } }),
    ];
});

type Field = [string, () => VNodeChild, string];
type Layer = [...Field, (element: HTMLElement) => Promise<void>, string];

export const LAYERS: Layer[] = [
    ['a select list', () => h(BaseSelect, { options, modelValue: 'a' }), '.select', press('Enter'), '[role="listbox"]'],
    ['a combobox list', () => h(BaseCombobox, { options, modelValue: 'a' }), '.combobox__input', press('ArrowDown'), '[role="listbox"]'],
    ['a date calendar', datePicker, calendarButton, click, '.date-picker__content'],
    ['a date range calendar', dateRange, calendarButton, click, '.date-picker__content'],
    ['a menu', () => h(RowActions, { name: 'Poster', items: [{ label: 'Modifier', icon: X, run: () => {} }] }), '[aria-haspopup="menu"]', press('Enter'), '[role="menu"]'],
    ['a popover', () => h(MultiSelectFilter, { label: 'Type', allLabel: 'Tous', resultLabel: '2', options: options.map((option) => ({ ...option, count: 1 })), modelValue: [] }), '.multi-select__trigger', click, '.multi-select__content'],
    ['a colour picker', () => h(BaseColorPicker, { label: 'Couleur', modelValue: '#336699' }), '.color-picker', click, '.color-picker__content'],
    ['a tooltip', () => [h('input', { class: 'beside' }), h(IconButton, { icon: X, label: 'Retirer' })], '.beside', hover, '.icon-button__tooltip'],
    ['a tooltip over a date segment', () => [datePicker(), h(IconButton, { icon: X, label: 'Retirer' })], '.date-picker__segment', hover, '.icon-button__tooltip'],
    ['a nested pop-in', () => h(Nested), '.nested', click, '.modal--stacked'],
];

export const FIELDS: Field[] = [
    ...LAYERS.map(([name, content, field]): Field => [`the field of ${name}`, content, field]),
    ['a date segment', datePicker, '.date-picker__segment'],
    ['a date range segment', dateRange, '.date-picker__segment'],
    ['a field of its own that keeps Escape', () => h('input', { class: 'own', onKeydown: (event: Event) => event.preventDefault() }), '.own'],
];
