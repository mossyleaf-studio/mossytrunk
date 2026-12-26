import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import SupplierOrderList from './SupplierOrderList.vue';
import type { SupplierOrder } from '../../../domain/supplierOrder.ts';
import { aSupplierOrder, aSupplierOrderLine } from '../../recordsHarness.ts';
import { findAll, textOf } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

const order = (overrides: Partial<SupplierOrder> = {}) => aSupplierOrder({
    lines: ['a', 'b', 'c', 'd'].map((id) => aSupplierOrderLine({ id })),
    ...overrides,
});

async function render(orders: SupplierOrder[]) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: { fr: { purchasing: { list: { lines: 'Lignes', status: 'Statut' }, status: { ordered: 'Commandée' } } } } });
    createApp({ render: () => h(SupplierOrderList, { orders }) }).use(i18n).mount(host);
    await nextTick();
    return host;
}

describe('SupplierOrderList', () => {
    it('gives the line count its own right-aligned column before the items', async () => {
        await render([order()]);
        const headers = [...host.querySelectorAll('th')];
        const lines = headers.findIndex((header) => header.textContent === 'Lignes');

        expect(lines).toBe(headers.findIndex((header) => header.textContent === 'purchasing.list.items') - 1);
        expect(present(headers[lines]).classList.contains('data-table__cell--number')).toBe(true);
        expect(textOf(present(findAll('tbody td', host)[lines]))).toBe('4');
    });

    it('keeps only the pill in the status cell', async () => {
        await render([order()]);
        const cell = present(findAll('tbody td', host).at(-1));

        expect(cell.textContent.trim()).toBe('Commandée');
        expect(cell.children).toHaveLength(1);
    });
});
