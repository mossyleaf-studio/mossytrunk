import { createApp, h } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import MergeSupplierOrderForm from './MergeSupplierOrderForm.vue';
import type { SupplierOrder } from '../../../domain/supplierOrder.ts';
import { toCents } from '../../../domain/cents.ts';
import { aSupplierOrder } from '../../recordsHarness.ts';
import { findAll, textOf } from '../../domHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

async function totalsShown(order: SupplierOrder, others: SupplierOrder[]) {
    document.body.dataset['locale'] = 'fr';
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: { fr: {} } });
    createApp({ render: () => h(MergeSupplierOrderForm, { order, orders: () => Promise.resolve(others), submit: () => Promise.resolve() }) }).use(i18n).mount(host);
    await vi.waitFor(() => expect(findAll('.merge-supplier-order-form__total', host)).toHaveLength(others.length));
    return findAll('.merge-supplier-order-form__total', host).map((total) => textOf(total).replace(/\s/g, ' '));
}

describe('MergeSupplierOrderForm', () => {
    it.each(['USD', 'EUR'] as const)('shows each total in its own currency when opened from an order in %s', async (currency) => {
        const totals = await totalsShown(aSupplierOrder({ currency }), [
            aSupplierOrder({ id: '2', currency: 'USD', total: toCents(50) }),
            aSupplierOrder({ id: '3', currency: 'EUR', total: toCents(50) }),
        ]);

        expect(totals).toEqual(['50,00 $US', '50,00 €']);
    });
});
