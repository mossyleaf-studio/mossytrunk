import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import VariantsInput from './VariantsInput.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

async function settle() {
    await new Promise((resolve) => setTimeout(resolve));
    await nextTick();
}

describe('VariantsInput', () => {
    it('drops a variant already typed in another case', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const variants = ref([]);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(VariantsInput, { modelValue: variants.value, 'onUpdate:modelValue': (labels) => { variants.value = labels; } }) }).use(i18n).mount(host);
        const type = async (label) => {
            const input = host.querySelector('input');
            input.value = label;
            input.dispatchEvent(new Event('input'));
            input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
            await settle();
        };

        await type('Vert');
        await type('vert');
        await type('Bleu');

        expect(variants.value).toEqual(['Vert', 'Bleu']);
        expect([...host.querySelectorAll('[data-reka-collection-item]')].map((chip) => chip.textContent.trim())).toEqual(['Vert', 'Bleu']);
    });
});
