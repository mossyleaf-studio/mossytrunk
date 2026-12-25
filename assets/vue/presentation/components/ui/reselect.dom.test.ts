import { createApp, h, nextTick, type Component } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import common from '../../../i18n/fr/common.json';
import ui from '../../../i18n/fr/ui.json';
import BaseCombobox from './BaseCombobox.vue';
import BaseSelect from './BaseSelect.vue';

const options = [{ value: 'a', label: 'Affiche' }, { value: 'b', label: 'Badge' }];

afterEach(() => {
    document.body.innerHTML = '';
});

const settle = async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
    await nextTick();
};

const press = async (element: Element | null | undefined, key: string) => {
    element?.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
    await settle();
};

const item = (label: string) => [...document.querySelectorAll('[role="option"]')].find((option) => option.textContent?.trim() === label);

function mount(component: Component) {
    const emitted: string[] = [];
    const host = document.body.appendChild(document.createElement('div'));
    createApp({ render: () => h(component, { options, modelValue: 'a', 'onUpdate:modelValue': (value: string) => emitted.push(value) }) })
        .use(createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, ui } } }))
        .mount(host);
    return emitted;
}

describe.each([
    ['BaseSelect', BaseSelect, 'button', async (label: string) => press(item(label), 'Enter')],
    ['BaseCombobox', BaseCombobox, '.combobox__trigger', async (label: string) => {
        item(label)?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        await settle();
    }],
])('%s', (_name, component, trigger, choose) => {
    it('emits only when the choice changes', async () => {
        const emitted = mount(component);
        const open = async () => {
            const button = document.querySelector<HTMLElement>(trigger);
            if (trigger === 'button') await press(button, 'Enter');
            else button?.click();
            await settle();
        };

        await open();
        expect(item('Affiche')).toBeDefined();
        await choose('Affiche');
        expect(emitted).toEqual([]);

        await open();
        await choose('Badge');
        expect(emitted).toEqual(['b']);
    });
});
