import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { describe, expect, it, vi } from 'vitest';
import { formatCents } from '../../../composables/useMoney.ts';
import products from '../../../i18n/fr/products.json';
import ProductPriceButton from './ProductPriceButton.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

describe('ProductPriceButton', () => {
    it('reads its amount then what it edits, and says when a channel follows the main price', async () => {
        const host = document.createElement('div');
        document.body.append(host);
        const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { products } } });
        const product = { sellingPrice: 900, formats: [{ name: 'A5', price: 900, channelPrices: {} }] };
        const channel = { id: 'etsy', name: 'Etsy', main: false };
        createApp({ render: () => h(ProductPriceButton, { product, channel, format: 'A5', main: 'Marchés' }) }).use(i18n).mount(host);
        await nextTick();

        const button = host.querySelector('button');
        expect(button.textContent.trim()).toBe(`${formatCents(900)} Modifier le prix Etsy — A5`);
        expect(button.querySelector('[aria-hidden="true"]')).toBeNull();
        expect(button.getAttribute('aria-label')).toBeNull();
        expect(host.textContent).toContain('suit Marchés');
        host.remove();
    });
});
