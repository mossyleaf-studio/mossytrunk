import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ProductForm from './ProductForm.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

const print = { id: 't1', name: 'Print', color: '#000000', code: 'PR', variants: ['15x15', '8x8'], archivedVariants: [], usualPrices: {}, prefixesNames: true, archived: false };
const card = { ...print, id: 't2', name: 'Carte', variants: [] };

let host;

afterEach(() => host.remove());

async function submitted(product) {
    const submit = vi.fn(() => Promise.resolve());
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(ProductForm, { product, submit, categories: [print, card], reloadCategories: vi.fn(), createCategory: vi.fn(), channels: [{ id: 'stand', name: 'Stand', main: false }] })) })
        .use(i18n)
        .component('CategorySelect', { render: () => null })
        .mount(host);
    await nextTick();
    host.querySelector('form').dispatchEvent(new Event('submit'));
    await nextTick();
    return submit.mock.calls[0][0];
}

const product = { kind: 'article', name: 'Lune', reference: 'L', sellingPrice: 300, channelPrices: {}, formats: [], variants: [], lowStockThreshold: 1, buyingPrice: 0 };

describe('ProductForm', () => {
    it('keeps the channel prices of a product given its first format', async () => {
        const payload = await submitted({ ...product, categoryId: 't1', variants: ['15x15'], channelPrices: { stand: 700 } });
        expect(payload.channelPrices).toEqual([{ channelId: 'stand', format: '15x15', price: 700 }]);
    });

    it('keeps the channel prices of the cheapest format when the last one goes', async () => {
        const formats = [{ name: '15x15', price: 500, channelPrices: { stand: 900 } }, { name: '8x8', price: 300, channelPrices: { stand: 400 } }];
        const payload = await submitted({ ...product, categoryId: 't2', formats });
        expect(payload.channelPrices).toEqual([{ channelId: 'stand', format: null, price: 400 }]);
    });

    it('sends a format left without a price as empty', async () => {
        const payload = await submitted({ ...product, categoryId: 't1', sellingPrice: null, variants: ['15x15'] });
        expect(payload.formatPrices).toEqual({ '15x15': null });
    });
});

describe('ProductForm given its categories a second time', () => {
    it.each([['there at opening', [print]], ['arriving later', []]])('keeps what is typed and still counts as changed, categories %s', async (_, first) => {
        const categories = ref(first);
        const dirty = ref(false);
        const submit = vi.fn(() => Promise.resolve());
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({
            render: () => h(TooltipProvider, null, () => h(ProductForm, {
                product: { ...product, categoryId: 't1', variants: ['15x15'], formats: [] },
                categories: categories.value,
                reloadCategories: vi.fn(),
                createCategory: vi.fn(),
                submit,
                channels: [],
                dirty: dirty.value,
                'onUpdate:dirty': (value) => (dirty.value = value),
            })),
        }).use(i18n).mount(host);
        await nextTick();
        const name = host.querySelector('input[type="text"][required]');
        name.value = 'Soleil';
        name.dispatchEvent(new Event('input'));
        await nextTick();
        categories.value = [{ ...print }];
        await nextTick();

        categories.value = [{ ...print, variants: ['15x15', '8x8'] }];
        await nextTick();
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await nextTick();

        expect(submit.mock.calls[0][0]).toMatchObject({ name: 'Soleil', variants: ['15x15'] });
        expect(dirty.value).toBe(true);
    });

    it('keeps a variant typed before the categories arrive, next to those of the product', async () => {
        const categories = ref([]);
        const submit = vi.fn(() => Promise.resolve());
        host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({
            render: () => h(TooltipProvider, null, () => h(ProductForm, {
                product: { ...product, categoryId: 't2', variants: ['rouge'], formats: [] },
                categories: categories.value,
                reloadCategories: vi.fn(),
                createCategory: vi.fn(),
                submit,
                channels: [],
            })),
        }).use(i18n).mount(host);
        await nextTick();
        const field = host.querySelector('.variants-input__field');
        field.focus();
        field.value = 'bleu';
        field.dispatchEvent(new Event('input'));
        field.blur();
        await new Promise((resolve) => setTimeout(resolve));

        categories.value = [card];
        await nextTick();
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await nextTick();

        expect(submit.mock.calls[0][0].variants).toEqual(['rouge', 'bleu']);
    });
});
