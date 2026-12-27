import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import TargetSearch from './TargetSearch.vue';
import { field, find, findAll, textOf } from '../../domHarness.ts';
import type { DiscountTarget } from '../../../domain/discountRule.ts';
import { aProduct } from '../../recordsHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const categories = [{ id: 't1', name: 'Print', color: null, archived: false, variants: [], archivedVariants: [] }];
const products = [aProduct({ name: 'Forêt', displayName: 'Print Forêt' })];

let host: HTMLElement;
const targets = ref<DiscountTarget[]>([]);

afterEach(() => {
    host.remove();
    document.body.innerHTML = '';
    targets.value = [];
});

async function settle() {
    for (let turn = 0; turn < 4; turn += 1) await nextTick();
}

async function mountSearch() {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TargetSearch, { modelValue: targets.value, 'onUpdate:modelValue': (value: DiscountTarget[]) => { targets.value = value; }, products, categories, label: 'Cibles' }) }).use(i18n).mount(host);
    await settle();
    return field('input', host);
}

async function typeIn(input: HTMLInputElement | HTMLTextAreaElement, text: string) {
    input.focus();
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await settle();
}

async function press(input: Element, key: string) {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
    input.dispatchEvent(event);
    await settle();
    return event;
}

describe('TargetSearch', () => {
    it('empties the search after a pick and keeps the focus in the field', async () => {
        const input = await mountSearch();
        await typeIn(input, 'For');

        expect(findAll('[role="option"]').map(textOf)).toEqual([expect.stringContaining('Print Forêt')]);
        find('[role="option"]').click();
        await settle();

        expect(targets.value).toHaveLength(1);
        expect(input.value).toBe('');
        expect(document.activeElement).toBe(input);
    });

    it('does not submit the form on Enter when nothing matches, and keeps the typed text', async () => {
        const input = await mountSearch();
        await typeIn(input, 'zzzz');

        expect((await press(input, 'Enter')).defaultPrevented).toBe(true);
        expect(input.value).toBe('zzzz');
        expect(targets.value).toEqual([]);
    });

    it('does not submit the form on Enter once Escape closed the list', async () => {
        const input = await mountSearch();
        await typeIn(input, 'For');
        await press(input, 'Escape');

        expect(findAll('[role="option"]')).toEqual([]);
        expect((await press(input, 'Enter')).defaultPrevented).toBe(true);
        expect(targets.value).toEqual([]);
    });

    it('chooses the highlighted result on Enter without submitting the form', async () => {
        const input = await mountSearch();
        await typeIn(input, 'For');
        await press(input, 'ArrowDown');

        expect((await press(input, 'Enter')).defaultPrevented).toBe(true);
        expect(targets.value).toHaveLength(1);
        expect(input.value).toBe('');
        expect(document.activeElement).toBe(input);
    });
});
