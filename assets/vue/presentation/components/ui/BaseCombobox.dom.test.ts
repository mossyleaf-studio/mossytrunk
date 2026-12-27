import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BaseCombobox from './BaseCombobox.vue';
import { field, findAll } from '../../domHarness.ts';

const chosen = vi.fn();

let host: HTMLElement;

afterEach(() => {
    host.remove();
    document.body.innerHTML = '';
    chosen.mockReset();
});

async function settle() {
    for (let turn = 0; turn < 4; turn += 1) await nextTick();
}

async function mountSearch(text: string) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(BaseCombobox, { options: [{ value: 'forest', label: 'Print Forêt' }], 'onUpdate:modelValue': chosen }) }).use(i18n).mount(host);
    await settle();
    const input = field('input', host);
    input.focus();
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await settle();
    return input;
}

async function press(input: Element, key: string) {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
    input.dispatchEvent(event);
    await settle();
    return event;
}

describe('BaseCombobox', () => {
    it('does not submit the form on Enter when nothing matches', async () => {
        const input = await mountSearch('zzzz');

        expect((await press(input, 'Enter')).defaultPrevented).toBe(true);
        expect(chosen).not.toHaveBeenCalled();
    });

    it('does not submit the form on Enter once Escape closed the list', async () => {
        const input = await mountSearch('For');
        await press(input, 'Escape');

        expect(findAll('[role="option"]')).toEqual([]);
        expect((await press(input, 'Enter')).defaultPrevented).toBe(true);
        expect(chosen).not.toHaveBeenCalled();
    });

    it('chooses the highlighted result on Enter without submitting the form', async () => {
        const input = await mountSearch('For');
        await press(input, 'ArrowDown');

        expect((await press(input, 'Enter')).defaultPrevented).toBe(true);
        expect(chosen).toHaveBeenCalledExactlyOnceWith('forest');
    });
});
