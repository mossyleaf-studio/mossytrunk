import { createApp, h, nextTick, reactive } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import ui from '../../i18n/fr/ui.json';
import BaseDatePicker from './BaseDatePicker.vue';
import BaseDateRangePicker from './BaseDateRangePicker.vue';

let app;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const settle = async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
    await nextTick();
};

const calendar = () => document.querySelector('.date-picker__content');

function mount(Picker, values, props = {}) {
    const model = reactive(values);
    const listeners = Object.fromEntries(Object.keys(values).map((name) => [`onUpdate:${name}`, (value) => { model[name] = value; }]));
    const host = document.createElement('div');
    document.body.append(host);
    app = createApp({ render: () => h(Picker, { ...props, ...model, ...listeners }) })
        .use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui } } }));
    app.mount(host);
    return model;
}

const button = (label) => document.querySelector(`button[aria-label="${label}"]`);
const segments = () => [...document.querySelectorAll('.date-picker__segment')];

async function openCalendar(...args) {
    const model = mount(...args);
    button('Ouvrir le calendrier').click();
    await settle();
    expect(calendar()).not.toBeNull();
    return model;
}

async function pick(day) {
    calendar().querySelector(`[data-value^="${day}"]:not([data-outside-view])`).click();
    await settle();
}

describe('BaseDatePicker', () => {
    it.each([
        ['another day', '2026-12-10', '2026-12-15', {}, '2026-12-15'],
        ['the day already chosen', '2026-12-10', '2026-12-10', {}, '2026-12-10'],
        ['a day, keeping the time', '2026-12-10T14:30', '2026-12-15', { withTime: true }, '2026-12-15T14:30'],
    ])('closes on %s', async (_case, initial, day, props, expected) => {
        const model = await openCalendar(BaseDatePicker, { modelValue: initial }, props);

        await pick(day);

        expect(model.modelValue).toBe(expected);
        expect(calendar()).toBeNull();
    });
});

describe('a clearable BaseDatePicker', () => {
    it.each([['given', '2026-12-10'], ['picked', '']])('empties a date %s and goes back to its first segment', async (_case, initial) => {
        const model = mount(BaseDatePicker, { modelValue: initial }, { clearable: true });
        model.modelValue = '2026-12-10';
        await settle();

        button('Effacer la date').click();
        await settle();

        expect(model.modelValue).toBe('');
        expect(segments().every((segment) => 'placeholder' in segment.dataset)).toBe(true);
        expect(document.activeElement).toBe(segments()[0]);
        expect(button('Effacer la date')).toBeNull();
    });

    it.each([['the date is empty', '', { clearable: true }], ['the date is required', '2026-12-10', {}]])('has no cross when %s', async (_case, modelValue, props) => {
        mount(BaseDatePicker, { modelValue }, props);
        await settle();

        expect(button('Effacer la date')).toBeNull();
    });
});

describe('BaseDateRangePicker', () => {
    it('stays open after the first day and closes on the second', async () => {
        const model = await openCalendar(BaseDateRangePicker, { start: '2026-12-01', end: '2026-12-02' });

        await pick('2026-12-10');
        expect(calendar()).not.toBeNull();

        await pick('2026-12-12');
        expect(model).toEqual({ start: '2026-12-10', end: '2026-12-12' });
        expect(calendar()).toBeNull();
    });
});
