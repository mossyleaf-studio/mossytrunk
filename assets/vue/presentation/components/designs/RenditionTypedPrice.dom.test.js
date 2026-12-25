import { createApp, h, nextTick, shallowRef } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RenditionCard from './RenditionCard.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

const rendition = (overrides = {}) => ({ id: 'd1', category: { id: 't1', name: 'Poster', prefixesNames: false }, productName: 'Aurore', displayName: 'Aurore', sellingPrice: 500, formats: [], productId: null, ...overrides });

let host;
let current;

const openCard = async (submit = async () => {}, categories = []) => {
    host = document.createElement('div');
    document.body.append(host);
    current = shallowRef(rendition());
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(RenditionCard, { rendition: current.value, categories, submit })) }).use(i18n).mount(host);
    await nextTick();
    host.querySelector('button[aria-label="designs.rendition.edit"]').click();
    await nextTick();
};
const priceInput = () => host.querySelector('[role="spinbutton"]');
const typePrice = async (value) => {
    priceInput().focus();
    priceInput().value = value;
    priceInput().dispatchEvent(new Event('input', { bubbles: true }));
    await nextTick();
};
const leavePriceAndSave = async () => {
    priceInput().blur();
    await nextTick();
    host.querySelector('form').dispatchEvent(new Event('submit'));
    await new Promise((resolve) => setTimeout(resolve));
};
const arrive = async (overrides) => {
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

        await arrive({ sellingPrice: 700 });

        expect(priceInput().value).toBe('12');
        await leavePriceAndSave();
        expect(submit).toHaveBeenCalledWith({ productName: 'Aurore', formatPrices: { '': 1200 } });
    });

    it('keeps the price being typed for a format just picked', async () => {
        await openCard(undefined, [{ id: 't1', variants: ['A4'], archivedVariants: [], usualPrices: {} }]);
        [...host.querySelectorAll('button')].find((button) => button.textContent.trim() === 'A4').click();
        await nextTick();
        await typePrice('12');

        await arrive({ sellingPrice: 700 });

        expect(priceInput().value).toBe('12');
    });

    it('keeps a price already typed when the design arrives again', async () => {
        const submit = vi.fn(async () => {});
        await openCard(submit);
        await typePrice('12');
        priceInput().blur();

        await arrive({ sellingPrice: 700 });

        await leavePriceAndSave();
        expect(submit).toHaveBeenCalledWith({ productName: 'Aurore', formatPrices: { '': 1200 } });
    });

    it('follows the price that arrives when the focused field was not typed in', async () => {
        await openCard();
        priceInput().focus();

        await arrive({ sellingPrice: 700 });

        expect(priceInput().value).toContain('7');
    });

    it('follows the price again once the typed one is left unchanged', async () => {
        await openCard();
        await typePrice('5');
        priceInput().blur();
        priceInput().focus();

        await arrive({ sellingPrice: 700 });

        expect(priceInput().value).toContain('7');
    });
});
