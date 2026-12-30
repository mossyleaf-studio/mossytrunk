import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BaseCombobox from './BaseCombobox.vue';
import { field, find, findAll, textOf } from '../../domHarness.ts';

const chosen = vi.fn();

let host: HTMLElement;

afterEach(() => {
    vi.useRealTimers();
    host.remove();
    document.body.innerHTML = '';
    chosen.mockReset();
});

async function settle() {
    for (let turn = 0; turn < 4; turn += 1) await nextTick();
}

const options = [{ value: 'forest', label: 'Print Forêt' }, { value: 'badge', label: 'Badge' }];

async function mount(initial = '') {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    const value = ref(initial);
    const update = (next: string) => { value.value = next; chosen(next); };
    createApp({ render: () => h(BaseCombobox, { options, modelValue: value.value, 'onUpdate:modelValue': update }) }).use(i18n).mount(host);
    await settle();
    return field('input', host);
}

async function typeIn(input: HTMLInputElement | HTMLTextAreaElement, text: string) {
    input.focus();
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await settle();
}

async function mountSearch(text: string) {
    const input = await mount();
    await typeIn(input, text);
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

    it('keeps and filters by what is typed right after Escape, past the deferred reset', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout'] });
        const input = await mountSearch('Bad');
        await press(input, 'Escape');

        await typeIn(input, input.value + 'For');
        vi.advanceTimersByTime(10);
        await settle();

        expect(input.value).toBe('For');
        expect(findAll('[role="option"]').map(textOf)).toEqual(['Print Forêt']);
    });

    it('shows the chosen label once closed without a pick, and the picked one after a pick', async () => {
        const input = await mount('forest');
        expect(input.value).toBe('Print Forêt');

        await typeIn(input, 'Bad');
        await press(input, 'Escape');
        expect(input.value).toBe('Print Forêt');

        await typeIn(input, 'Bad');
        find('[role="option"]').click();
        await settle();
        expect(chosen).toHaveBeenCalledExactlyOnceWith('badge');
        expect(input.value).toBe('Badge');
    });
});
