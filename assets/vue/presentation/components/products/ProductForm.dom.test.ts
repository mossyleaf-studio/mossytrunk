import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ProductForm from './ProductForm.vue';
import { field, find } from '../../domHarness.ts';
import { toCents } from '../../../domain/cents.ts';
import type { Category, Product } from '../../../domain/product.ts';
import type { ProductPayload } from '../../../domain/productPayload.ts';
import { aCategory, aChannel, aProduct } from '../../recordsHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const print = aCategory({ variants: ['15x15', '8x8'] });
const card = { ...print, id: 't2', name: 'Carte', variants: [] };

let host: HTMLElement;

afterEach(() => host.remove());

const submitter = () => vi.fn<(payload: ProductPayload) => Promise<void>>(async () => {});
const sent = (submit: ReturnType<typeof submitter>) => present(submit.mock.calls[0])[0];

async function submitted(product: Product) {
    const submit = submitter();
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(ProductForm, { product, submit, categories: [print, card], reloadCategories: vi.fn(), createCategory: vi.fn(), channels: [aChannel()] })) })
        .use(i18n)
        .component('CategorySelect', { render: () => null })
        .mount(host);
    await nextTick();
    find('form', host).dispatchEvent(new Event('submit'));
    await nextTick();
    return sent(submit);
}

const product = aProduct();

describe('ProductForm', () => {
    it('keeps the channel prices of a product given its first format', async () => {
        const payload = await submitted({ ...product, categoryId: 't1', variants: ['15x15'], channelPrices: { stand: toCents(7) } });
        expect(payload.channelPrices).toEqual([{ channelId: 'stand', format: '15x15', price: 700 }]);
    });

    it('keeps the channel prices of the cheapest format when the last one goes', async () => {
        const formats = [{ name: '15x15', price: toCents(5), channelPrices: { stand: toCents(9) } }, { name: '8x8', price: toCents(3), channelPrices: { stand: toCents(4) } }];
        const payload = await submitted({ ...product, categoryId: 't2', formats });
        expect(payload.channelPrices).toEqual([{ channelId: 'stand', format: null, price: 400 }]);
    });

    it('sends a format left without a price as empty', async () => {
        const unpriced = Object.assign(aProduct({ categoryId: 't1', variants: ['15x15'] }), { sellingPrice: null });
        const payload = await submitted(unpriced);
        expect(payload.formatPrices).toEqual({ '15x15': null });
    });
});

describe('ProductForm given its categories a second time', () => {
    it.each([['there at opening', [print]], ['arriving later', []]])('keeps what is typed and still counts as changed, categories %s', async (_, first) => {
        const categories = ref(first);
        const dirty = ref(false);
        const submit = submitter();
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
                'onUpdate:dirty': (value: boolean) => (dirty.value = value),
            })),
        }).use(i18n).mount(host);
        await nextTick();
        const name = field('input[type="text"][required]', host);
        name.value = 'Soleil';
        name.dispatchEvent(new Event('input'));
        await nextTick();
        categories.value = [{ ...print }];
        await nextTick();

        categories.value = [{ ...print, variants: ['15x15', '8x8'] }];
        await nextTick();
        find('form', host).dispatchEvent(new Event('submit'));
        await nextTick();

        expect(sent(submit)).toMatchObject({ name: 'Soleil', variants: ['15x15'] });
        expect(dirty.value).toBe(true);
    });

    it('keeps a variant typed before the categories arrive, next to those of the product', async () => {
        const categories = ref<Category[]>([]);
        const submit = submitter();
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
        const variant = field('.variants-input__field', host);
        variant.focus();
        variant.value = 'bleu';
        variant.dispatchEvent(new Event('input'));
        variant.blur();
        await new Promise((resolve) => setTimeout(resolve));

        categories.value = [card];
        await nextTick();
        find('form', host).dispatchEvent(new Event('submit'));
        await nextTick();

        expect(sent(submit).variants).toEqual(['rouge', 'bleu']);
    });
});
