import { createApp, h, nextTick, shallowRef, type ShallowRef } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RenditionCard from './RenditionCard.vue';
import { field, find, withText } from '../../domHarness.ts';
import { toCents } from '../../../domain/cents.ts';
import type { Rendition } from '../../../domain/design.ts';
import type { Category } from '../../../domain/product.ts';
import { aCategory } from '../../recordsHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const rendition = (overrides: Partial<Rendition> = {}): Rendition => ({ id: 'd1', category: { id: 't1', name: 'Poster', prefixesNames: false }, productName: 'Aurore', displayName: 'Aurore', sellingPrice: toCents(5), formats: [], productId: null, ...overrides });

let host: HTMLElement;
let current: ShallowRef<Rendition>;

const openCard = async (submit: () => Promise<void> = async () => {}, categories: Category[] = []) => {
    host = document.createElement('div');
    document.body.append(host);
    current = shallowRef(rendition());
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(RenditionCard, { rendition: current.value, categories, submit })) }).use(i18n).mount(host);
    await nextTick();
    find('button[aria-label="designs.rendition.edit"]', host).click();
    await nextTick();
};
const priceInput = () => field('[role="spinbutton"]', host);
const typePrice = async (value: string) => {
    priceInput().focus();
    priceInput().value = value;
    priceInput().dispatchEvent(new Event('input', { bubbles: true }));
    await nextTick();
};
const leavePriceAndSave = async () => {
    priceInput().blur();
    await nextTick();
    find('form', host).dispatchEvent(new Event('submit'));
    await new Promise((resolve) => setTimeout(resolve));
};
const arrive = async (overrides: Partial<Rendition>) => {
    current.value = rendition(overrides);
    await nextTick();
    await nextTick();
};

afterEach(() => host.remove());

describe('RenditionCard typed price', () => {
    it('keeps the price being typed when the design arrives again with another one, and saves it', async () => {
        const submit = vi.fn(async () => {});
        await openCard(submit);
        await typePrice('12');

        await arrive({ sellingPrice: toCents(7) });

        expect(priceInput().value).toBe('12');
        await leavePriceAndSave();
        expect(submit).toHaveBeenCalledWith({ productName: 'Aurore', formatPrices: { '': 1200 } });
    });

    it('keeps the price being typed for a format just picked', async () => {
        await openCard(undefined, [aCategory({ name: 'Poster', variants: ['A4'] })]);
        withText(host.querySelectorAll('button'), 'A4').click();
        await nextTick();
        await typePrice('12');

        await arrive({ sellingPrice: toCents(7) });

        expect(priceInput().value).toBe('12');
    });

    it('keeps a price already typed when the design arrives again', async () => {
        const submit = vi.fn(async () => {});
        await openCard(submit);
        await typePrice('12');
        priceInput().blur();

        await arrive({ sellingPrice: toCents(7) });

        await leavePriceAndSave();
        expect(submit).toHaveBeenCalledWith({ productName: 'Aurore', formatPrices: { '': 1200 } });
    });

    it('follows the price that arrives when the focused field was not typed in', async () => {
        await openCard();
        priceInput().focus();

        await arrive({ sellingPrice: toCents(7) });

        expect(priceInput().value).toContain('7');
    });

    it('follows the price again once the typed one is left unchanged', async () => {
        await openCard();
        await typePrice('5');
        priceInput().blur();
        priceInput().focus();

        await arrive({ sellingPrice: toCents(7) });

        expect(priceInput().value).toContain('7');
    });
});
