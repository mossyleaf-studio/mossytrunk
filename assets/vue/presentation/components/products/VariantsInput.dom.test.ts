import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import VariantsInput from './VariantsInput.vue';
import { field, findAll, textOf } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

async function settle() {
    await new Promise((resolve) => setTimeout(resolve));
    await nextTick();
}

describe('VariantsInput', () => {
    it('drops a variant already typed in another case', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const variants = ref<string[]>([]);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(VariantsInput, { modelValue: variants.value, 'onUpdate:modelValue': (labels: string[]) => { variants.value = labels; } }) }).use(i18n).mount(host);
        const type = async (label: string) => {
            const input = field('input', host);
            input.value = label;
            input.dispatchEvent(new Event('input'));
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
            await settle();
        };

        await type('Vert');
        await type('vert');
        await type('Bleu');

        expect(variants.value).toEqual(['Vert', 'Bleu']);
        expect(findAll('[data-reka-collection-item]', host).map(textOf)).toEqual(['Vert', 'Bleu']);
    });
});
