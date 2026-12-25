import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RenditionCard from './RenditionCard.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));
const offered = { formats: [] };

let host;

const saveCard = async (formats, pick = null) => {
    host = document.createElement('div');
    document.body.append(host);
    const submit = vi.fn(async () => {});
    const rendition = { id: 'd1', category: { id: 't1', name: 'Poster', prefixesNames: false }, productName: 'Aurore', displayName: 'Aurore', sellingPrice: 500, formats, productId: null };
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(RenditionCard, { rendition, submit, categories: [{ id: 't1', usualPrices: { '8x8': 300 }, variants: offered.formats, archivedVariants: [] }] })) }).use(i18n).mount(host);
    await nextTick();
    host.querySelector('button[aria-label="designs.rendition.edit"]').click();
    await nextTick();
    if (pick) {
        [...host.querySelectorAll('.variant-picker__chip')].find((chip) => chip.textContent.trim() === pick).click();
        await nextTick();
    }
    host.querySelector('form').dispatchEvent(new Event('submit'));
    await new Promise((resolve) => setTimeout(resolve));
    return submit;
};

afterEach(() => {
    offered.formats = [];
    host.remove();
});

describe('RenditionCard prices', () => {
    it('sends the one price of a category without formats', async () => {
        expect(await saveCard([])).toHaveBeenCalledWith({ productName: 'Aurore', formatPrices: { '': 500 } });
    });

    it('sends a price per format, a newly picked one at its usual price', async () => {
        offered.formats = ['15x15', '8x8'];

        const submit = await saveCard([{ name: '15x15', price: 500 }], '8x8');

        expect(submit).toHaveBeenCalledWith({ productName: 'Aurore', formatPrices: { '15x15': 500, '8x8': 300 } });
    });
});
