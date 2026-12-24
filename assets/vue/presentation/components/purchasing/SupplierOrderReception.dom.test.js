import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import SupplierOrderReception from './SupplierOrderReception.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

const line = (id, orderedQuantity) => ({ id, label: id, orderedQuantity, totalPrice: 100, landedCost: 100, plannedUnitCost: 10 });
const order = { currency: 'EUR', exchangeRate: null, lines: [line('Sticker', 3), line('Print', 7)] };

let host;

afterEach(() => host.remove());

const press = async (label) => {
    [...host.querySelectorAll('button')].find((button) => button.textContent.trim() === label).click();
    await new Promise((resolve) => setTimeout(resolve));
    await nextTick();
};

describe('SupplierOrderReception refusal', () => {
    it('says why on the refused line and keeps what was counted', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const submit = async () => { throw Object.assign(new Error('refused'), { fieldErrors: { 'lines[1].received': 'Trop grand' } }); };
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(TooltipProvider, null, () => h(SupplierOrderReception, { order, submit })) }).use(i18n).mount(host);
        await nextTick();

        await press('purchasing.reception.allArrived');
        await press('purchasing.reception.allArrived');
        await press('purchasing.reception.validate');

        const rows = [...host.querySelectorAll('tbody tr')];
        expect(rows.map((row) => row.querySelector('[role="alert"]')?.textContent ?? null)).toEqual([null, 'Trop grand']);
        expect(rows[1].children[2].textContent).toContain('7');
    });
});
