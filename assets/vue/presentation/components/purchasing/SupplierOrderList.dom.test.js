import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import SupplierOrderList from './SupplierOrderList.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

const order = (overrides = {}) => ({
    id: '1',
    reference: 'CMF-1',
    supplierReference: null,
    supplier: { name: 'Atelier' },
    orderedOn: '2026-09-01',
    status: 'ordered',
    total: 25_200,
    currency: 'EUR',
    orderedUnits: 12,
    receivedUnits: null,
    lines: [{}, {}, {}, {}],
    ...overrides,
});

async function render(orders) {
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
        expect(headers[lines].classList.contains('data-table__cell--number')).toBe(true);
        expect(host.querySelectorAll('tbody td')[lines].textContent.trim()).toBe('4');
    });

    it('keeps only the pill in the status cell', async () => {
        await render([order()]);
        const cell = [...host.querySelectorAll('tbody td')].at(-1);

        expect(cell.textContent.trim()).toBe('Commandée');
        expect(cell.children).toHaveLength(1);
    });
});
