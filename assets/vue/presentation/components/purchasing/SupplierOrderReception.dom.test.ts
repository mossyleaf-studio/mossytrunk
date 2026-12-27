import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import SupplierOrderReception from './SupplierOrderReception.vue';
import { field, find, withText } from '../../domHarness.ts';
import { aSupplierOrder, aSupplierOrderLine } from '../../recordsHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const line = (id: string, orderedQuantity: number) => aSupplierOrderLine({ id, label: id, orderedQuantity });
const order = aSupplierOrder({ lines: [line('Sticker', 3), line('Print', 7)] });

let host: HTMLElement;

afterEach(() => host.remove());

const press = async (label: string) => {
    withText(host.querySelectorAll<HTMLButtonElement>('.reception__panel--current button'), label).click();
    await new Promise((resolve) => setTimeout(resolve));
    await nextTick();
};

async function mount(submit: () => Promise<unknown>) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(SupplierOrderReception, { order, submit })) }).use(i18n).mount(host);
    await nextTick();
}

const current = () => host.querySelector('.reception__panel--current')?.getAttribute('aria-label');

describe('SupplierOrderReception double click', () => {
    it('ignores the second click on a panel button', async () => {
        await mount(async () => undefined);
        await press('purchasing.reception.allArrived');
        withText(host.querySelectorAll<HTMLButtonElement>('.reception__panel--current button'), 'purchasing.reception.previous').dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 2 }));
        await nextTick();

        expect(current()).toBe('purchasing.reception.lineOf');
        expect(host.querySelector('.reception__panel--current h3')?.textContent).toBe('Print');
    });
});

describe('SupplierOrderReception double tap', () => {
    it('moves by one step when two clicks land on the same spot, both counted as single clicks', async () => {
        await mount(async () => undefined);
        const tap = async () => {
            withText(host.querySelectorAll<HTMLButtonElement>('.reception__panel--current button'), 'purchasing.reception.allArrived')
                .dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 1, clientX: 40, clientY: 80 }));
            await nextTick();
        };

        await tap();
        await tap();

        expect(host.querySelector('.reception__panel--current h3')?.textContent).toBe('Print');
        expect(host.querySelector<HTMLInputElement>('.reception__panel--current input')?.value).toBe('');
    });
});

describe('SupplierOrderReception refusal', () => {
    it('says why on the refused line and keeps what was counted', async () => {
        await mount(async () => { throw Object.assign(new Error('refused'), { fieldErrors: { 'lines[1].received': 'Trop grand' } }); });

        await press('purchasing.reception.allArrived');
        await press('purchasing.reception.allArrived');
        await press('purchasing.reception.validate');

        const rows = [...host.querySelectorAll('tbody tr')];
        expect(rows.map((row) => row.querySelector('[role="alert"]')?.textContent ?? null)).toEqual([null, 'Trop grand']);
        expect(present(present(rows[1]).children[2]).textContent).toContain('7');
    });
});

describe('SupplierOrderReception cleared quantity', () => {
    it('counts the line as not counted', async () => {
        await mount(async () => undefined);
        await press('purchasing.reception.allArrived');
        await press('purchasing.reception.previous');
        const next = () => find('.reception__panel--current [data-focus="next"]', host);
        expect(next().getAttribute('aria-disabled')).toBeNull();

        const input = field('.reception__panel--current input', host);
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        await nextTick();

        expect(next().getAttribute('aria-disabled')).toBe('true');
    });
});
