import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import VariantPicker from './VariantPicker.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

describe('VariantPicker', () => {
    it('presses a selected variant spelled differently and keeps it when another is unticked', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const selected = ref(['Vert', 'Rouge']);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(VariantPicker, { options: ['vert', 'Rouge'], modelValue: selected.value, 'onUpdate:modelValue': (labels) => { selected.value = labels; } }) }).use(i18n).mount(host);
        await nextTick();
        const chips = [...host.querySelectorAll('button')];

        expect(chips.map((chip) => chip.getAttribute('aria-pressed'))).toEqual(['true', 'true']);
        chips[1].click();
        await nextTick();

        expect(selected.value).toEqual(['Vert']);
    });
});
