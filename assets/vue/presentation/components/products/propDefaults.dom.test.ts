import { createApp, h, nextTick, reactive, type Component } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BatchChannelPrice from './BatchChannelPrice.vue';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';
import TargetSearch from '../discounts/TargetSearch.vue';
import ProductList from './ProductList.vue';
import OrderSupplies from '../orders/OrderSupplies.vue';
import { emptyChannelPriceChange } from '../../../domain/useChannelPrices.ts';
import { toCents } from '../../../domain/cents.ts';

vi.mock('../../../i18n/index.js', () => ({ t: (key: string) => key }));

document.body.dataset['locale'] = 'fr';

afterEach(() => {
    document.body.innerHTML = '';
});

async function mounted(component: Component, props: Record<string, unknown>) {
    const host = document.body.appendChild(document.createElement('div'));
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(component, props)) }).use(i18n).mount(host);
    await nextTick();
    return host;
}

describe('a prop of a sales component', () => {
    it('lets an order supply be removed when not told otherwise', async () => {
        const host = await mounted(OrderSupplies, { supplies: [{ id: 's', productId: 'p', label: 'Sachet', quantity: 1, cost: toCents(1) }] });

        expect(host.querySelector('.data-table__cell--actions button')).not.toBeNull();
    });

    it('shows the price columns of a product list when not told otherwise', async () => {
        const product = { id: 'p', displayName: 'Sachet', categoryName: 'Divers', variants: [], stock: [], onHand: 1, salesYear: 2026, sellingPrice: toCents(1), stockUnitCost: toCents(1), sales: toCents(1), formats: [] };
        const host = await mounted(ProductList, { products: [product], categoryColors: new Map(), checkedIds: [] });

        expect(host.textContent).toContain('products.list.sellingPrice');
    });

    it('lets variants be moved when not told otherwise', async () => {
        const host = await mounted(CategoryVariantsEditor, { modelValue: ['Nuit', 'Aube'], rename: vi.fn() });

        expect(host.querySelector('[aria-label="products.categories.variants.moveUp"]')).not.toBeNull();
    });

    it('marks no discount target as invalid when not told otherwise', async () => {
        const host = await mounted(TargetSearch, { modelValue: [{ kind: 'product', id: 'p', variant: '', collectionId: '' }], products: [], categories: [], label: 'Cibles' });

        expect(host.querySelector('.target-chip')?.classList.contains('target-chip--invalid')).toBe(false);
    });

    it('writes a batch price change into the object it was given', async () => {
        const change = reactive({ ...emptyChannelPriceChange(), target: 'shop' });
        await mounted(BatchChannelPrice, { modelValue: change, channels: [{ id: 'stand', name: 'Stand', main: true }, { id: 'shop', name: 'Boutique', main: false }], products: [], format: '__none__' });

        expect(change.source).toBe('stand');
    });
});
