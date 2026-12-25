import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryForm from './CategoryForm.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

const print = () => ({ id: 't1', name: 'Print', color: '#000000', code: 'PR', variants: ['A4'], archivedVariants: [], usualPrices: {}, prefixesNames: true, archived: false });

let host;

afterEach(() => host.remove());

describe('CategoryForm given its category a second time', () => {
    it('keeps everything typed', async () => {
        const category = ref(print());
        const submit = vi.fn(() => Promise.resolve());
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({
            render: () => h(TooltipProvider, null, () => h(CategoryForm, { category: category.value, categories: [category.value], defaultColor: '#000000', renameVariant: vi.fn(), suggestCode: vi.fn(async () => ''), submit })),
        }).use(i18n).mount(host);
        await nextTick();
        const name = host.querySelector('input[type="text"]');
        name.value = 'Affiche';
        name.dispatchEvent(new Event('input'));
        await nextTick();

        category.value = { ...print(), name: 'Tirage', variants: ['A3'] };
        await nextTick();
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await new Promise((resolve) => setTimeout(resolve));

        expect(submit.mock.calls[0][0]).toMatchObject({ name: 'Affiche', variants: ['A4'] });
    });
});
