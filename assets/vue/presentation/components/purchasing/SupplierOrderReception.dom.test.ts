import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import SupplierOrderReception from './SupplierOrderReception.vue';
import { withText } from '../../domHarness.ts';
import { aSupplierOrder, aSupplierOrderLine } from '../../recordsHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const line = (id: string, orderedQuantity: number) => aSupplierOrderLine({ id, label: id, orderedQuantity });
const order = aSupplierOrder({ lines: [line('Sticker', 3), line('Print', 7)] });

let host: HTMLElement;

afterEach(() => host.remove());

const press = async (label: string) => {
    withText(host.querySelectorAll('button'), label).click();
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
        expect(present(present(rows[1]).children[2]).textContent).toContain('7');
    });
});
