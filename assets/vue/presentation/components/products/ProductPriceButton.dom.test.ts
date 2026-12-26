import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { describe, expect, it, vi } from 'vitest';
import { formatCents } from '../../../i18n/useMoney.ts';
import products from '../../../i18n/fr/products.json';
import ProductPriceButton from './ProductPriceButton.vue';
import { find } from '../../domHarness.ts';
import { toCents } from '../../../domain/cents.ts';
import { aChannel, aProduct } from '../../recordsHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

describe('ProductPriceButton', () => {
    it('reads its amount then what it edits, and says when a channel follows the main price', async () => {
        const host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { products } } });
        const product = aProduct({ sellingPrice: toCents(9), formats: [{ name: 'A5', price: toCents(9), channelPrices: {} }] });
        const channel = aChannel({ id: 'etsy', name: 'Etsy' });
        createApp({ render: () => h(ProductPriceButton, { product, channel, format: 'A5', main: 'Marchés' }) }).use(i18n).mount(host);
        await nextTick();

        const button = find('button', host);
        expect(button.textContent.trim()).toBe(`${formatCents(toCents(9))} Modifier le prix Etsy — A5`);
        expect(button.querySelector('[aria-hidden="true"]')).toBeNull();
        expect(button.getAttribute('aria-label')).toBeNull();
        expect(host.textContent).toContain('suit Marchés');
        host.remove();
    });
});
