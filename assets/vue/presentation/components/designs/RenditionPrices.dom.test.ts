import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RenditionCard from './RenditionCard.vue';
import { find, findAll, withText } from '../../domHarness.ts';
import { toCents } from '../../../domain/cents.ts';
import type { Rendition } from '../../../domain/design.ts';
import { aCategory } from '../../recordsHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));
const offered: { formats: string[] } = { formats: [] };

let host: HTMLElement;

const saveCard = async (formats: Rendition['formats'], pick: string | null = null) => {
    host = document.createElement('div');
    document.body.append(host);
    const submit = vi.fn(async () => {});
    const rendition: Rendition = { id: 'd1', category: { id: 't1', name: 'Poster', prefixesNames: false }, productName: 'Aurore', displayName: 'Aurore', sellingPrice: toCents(5), formats, productId: null };
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(RenditionCard, { rendition, submit, categories: [aCategory({ name: 'Poster', usualPrices: { '8x8': toCents(3) }, variants: offered.formats })] })) }).use(i18n).mount(host);
    await nextTick();
    find('button[aria-label="designs.rendition.edit"]', host).click();
    await nextTick();
    if (pick) {
        withText(findAll('.variant-picker__chip', host), pick).click();
        await nextTick();
    }
    find('form', host).dispatchEvent(new Event('submit'));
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

        const submit = await saveCard([{ name: '15x15', price: toCents(5) }], '8x8');

        expect(submit).toHaveBeenCalledWith({ productName: 'Aurore', formatPrices: { '15x15': 500, '8x8': 300 } });
    });
});
