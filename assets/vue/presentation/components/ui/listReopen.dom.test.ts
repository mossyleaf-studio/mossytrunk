import { createApp, h, nextTick, type Component } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BaseCombobox from './BaseCombobox.vue';
import TargetSearch from '../discounts/TargetSearch.vue';
import { field, find, findAll } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

afterEach(() => {
    document.head.querySelector('style[data-leave]')?.remove();
    document.body.innerHTML = '';
});

async function settle() {
    for (let turn = 0; turn < 4; turn += 1) await nextTick();
}

async function press(input: Element, key: string) {
    input.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
    await settle();
}

const lists: [string, Component, Record<string, unknown>][] = [
    ['BaseCombobox', BaseCombobox, { options: [{ value: 'forest', label: 'Print Forêt' }] }],
    ['TargetSearch', TargetSearch, { modelValue: [], products: [], categories: [{ id: 't1', name: 'Print', color: null, archived: false }], label: 'Cibles' }],
];

describe.each(lists)('%s', (_name, component, props) => {
    it('hides nothing from screen readers when reopened while the list is still closing', async () => {
        const style = document.createElement('style');
        style.dataset['leave'] = '';
        style.textContent = '.popover[data-state="closed"] { animation-name: popover-leave; }';
        document.head.append(style);
        const host = document.createElement('div');
        document.body.append(host);
        createApp({ render: () => h(component, props) }).use(createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} })).mount(host);
        await settle();
        const input = field('input', host);
        input.click();
        await settle();
        await press(input, 'Escape');
        expect(find('[role="listbox"]').dataset['state']).toBe('closed');

        input.click();
        await settle();

        expect(find('[role="listbox"]').dataset['state']).toBe('open');
        expect(findAll('[role="option"]')).toHaveLength(1);
        expect(findAll('[data-aria-hidden]')).toEqual([]);
    });
});
