import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import products from '../../../i18n/fr/products.json';
import stock from '../../../i18n/fr/stock.json';
import ProductCaption from './ProductCaption.vue';
import { toCents } from '../../../domain/cents.ts';
import { textOf } from '../../domHarness.ts';

let host: HTMLElement;

afterEach(() => host.remove());

async function mount(props: InstanceType<typeof ProductCaption>['$props']) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { products, stock } } });
    createApp({ render: () => h(ProductCaption, props) }).use(i18n).mount(host);
    await nextTick();
}

const text = () => textOf(host).replace(/\s+/g, ' ').trim();

describe('ProductCaption', () => {
    it('reads the stock and its potential on one line with the alerts', async () => {
        await mount({ potential: { units: 3938, turnover: toCents(28781), revenue: toCents(19543), stockCost: toCents(0), urssaf: toCents(0) }, lowStockCount: 2, missingCostCount: 1 });
        expect(text()).toContain('en stock · CA potentiel');
        expect(text()).toContain('revenu potentiel');
        expect(text()).toContain('2 produits en stock bas');
        expect(text()).toContain("1 produit sans coût d'achat");
    });

    it('shows nothing when there is neither a potential nor an alert', async () => {
        await mount({ potential: null });
        expect(host.querySelector('.product-caption')).toBeNull();
    });

    it('keeps a pressed alert visible when its count falls to zero', async () => {
        await mount({ potential: null, lowStock: true });
        expect(host.querySelectorAll('.product-caption__alert')).toHaveLength(1);
    });
});
