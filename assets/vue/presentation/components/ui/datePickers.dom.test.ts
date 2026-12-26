import { createApp, h, nextTick, reactive, type App, type Component } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import en from '../../../i18n/en/ui.json';
import ui from '../../../i18n/fr/ui.json';
import BaseDatePicker from './BaseDatePicker.vue';
import BaseDateRangePicker from './BaseDateRangePicker.vue';
import { find, findAll, found } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const settle = async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
    await nextTick();
};

const calendar = () => document.querySelector('.date-picker__content');

function mount(Picker: Component, values: Record<string, string>, props: Record<string, unknown> = {}, locale = 'fr') {
    const model = reactive(values);
    const listeners = Object.fromEntries(Object.keys(values).map((name) => [`onUpdate:${name}`, (value: string) => { model[name] = value; }]));
    const host = document.createElement('div');
    document.body.append(host);
    app = createApp({ render: () => h(Picker, { ...props, ...model, ...listeners }) })
        .use(createI18n({ legacy: false, locale, messages: { fr: { ui }, en: { ui: en } } }));
    app.mount(host);
    return model;
}

const button = (label: string) => document.querySelector(`button[aria-label="${label}"]`);
const press = (label: string) => find(`button[aria-label="${label}"]`).click();
const segments = () => findAll('.date-picker__segment');

async function openCalendar(...args: Parameters<typeof mount>) {
    const model = mount(...args);
    press('Ouvrir le calendrier');
    await settle();
    expect(calendar()).not.toBeNull();
    return model;
}

async function pick(day: string) {
    find(`[data-value^="${day}"]:not([data-outside-view])`, found(calendar(), Element)).click();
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

        expect(model['modelValue']).toBe(expected);
        expect(calendar()).toBeNull();
    });
});

describe('the cross of a BaseDatePicker', () => {
    it.each([['given', '2026-12-10'], ['picked', '']])('empties a date %s and goes back to its first segment', async (_case, initial) => {
        const model = mount(BaseDatePicker, { modelValue: initial });
        model['modelValue'] = '2026-12-10';
        await settle();

        press('Effacer la date');
        await settle();

        expect(model['modelValue']).toBe('');
        expect(segments().every((segment) => 'placeholder' in segment.dataset)).toBe(true);
        expect(document.activeElement).toBe(segments()[0]);
        expect(button('Effacer la date')).toBeNull();
    });

    it.each([['the date is empty', '', {}], ['the date is required', '2026-12-10', { required: true }]])('is absent when %s', async (_case, modelValue, props) => {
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

describe('the calendar of a date picker', () => {
    it.each([
        ['BaseDatePicker', BaseDatePicker, { modelValue: '2026-12-10' }, 'fr', 'Ouvrir le calendrier', /^Calendrier, /],
        ['BaseDatePicker', BaseDatePicker, { modelValue: '2026-12-10' }, 'en', 'Open calendar', /^Calendar, /],
        ['BaseDateRangePicker', BaseDateRangePicker, { start: '2026-12-10', end: '2026-12-12' }, 'fr', 'Ouvrir le calendrier', /^Calendrier, /],
        ['BaseDateRangePicker', BaseDateRangePicker, { start: '2026-12-10', end: '2026-12-12' }, 'en', 'Open calendar', /^Calendar, /],
    ])('of a %s is announced in the language of the app (%#)', async (_name, Picker, values, locale, opener, label) => {
        mount(Picker, values, {}, locale);
        press(opener);
        await settle();

        expect(found(find('.date-picker__header', found(calendar(), Element)).parentElement, HTMLElement).getAttribute('aria-label')).toMatch(label);
    });
});

describe.each([
    ['fr', ['jour', 'mois', 'année', 'heure', 'minute'], 'Vide'],
    ['en', ['day', 'month', 'year', 'hour', 'minute'], 'Empty'],
])('the parts of a date field in %s', (locale, names, empty) => {
    const labels = () => segments().map((segment) => segment.getAttribute('aria-label'));
    const values = () => segments().map((segment) => segment.getAttribute('aria-valuetext'));

    it('are named and said empty in that language', async () => {
        mount(BaseDatePicker, { modelValue: '' }, { withTime: true }, locale);
        await settle();

        expect([...labels()].sort()).toEqual([...names].sort());
        expect(values()).toEqual(names.map(() => empty));
    });

    it('say a filled hour on the 24-hour clock, without an English day period', async () => {
        mount(BaseDatePicker, { modelValue: '2026-12-10T16:05' }, { withTime: true }, locale);
        await settle();

        expect(values()[labels().indexOf(present(names[3]))]).toBe('16');
    });

    it('are named in both halves of a range, and say their value once filled', async () => {
        mount(BaseDateRangePicker, { start: '2026-12-10', end: '' }, {}, locale);
        await settle();

        expect([...labels()].sort()).toEqual([...names.slice(0, 3), ...names.slice(0, 3)].sort());
        expect(values().slice(0, 3)).not.toContain(empty);
        expect(values().slice(3)).toEqual([empty, empty, empty]);
    });
});
