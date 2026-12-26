import { createApp, h, nextTick, reactive, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import SupplierOrderLines from './SupplierOrderLines.vue';
import { toCents } from '../../../domain/cents.ts';
import type { SupplierOrderFormLine } from '../../../domain/supplierOrder.ts';
import type { Grouped, PriceGroup } from '../../../domain/supplierOrderGroups.ts';
import { findAll, textOf } from '../../domHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const line = (productId: string, group: string | null = null): SupplierOrderFormLine => ({ productId, variant: null, label: productId, quantity: 1, totalPrice: group ? null : toCents(1), received: null, group });

let app: App;
let host: HTMLElement;

afterEach(() => {
    app.unmount();
    host.remove();
});

const settle = async () => {
    await new Promise((resolve) => setTimeout(resolve));
    await nextTick();
};

async function mount(lines: SupplierOrderFormLine[], groups: PriceGroup[] = []) {
    const state = reactive({ lines, groups });
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    app = createApp({ render: () => h(TooltipProvider, null, () => h(SupplierOrderLines, { lines: state.lines, groups: state.groups, currency: 'EUR', errors: {}, prices: state.lines.map(() => null), unitCosts: state.lines.map(() => toCents(0)), subtotal: toCents(0) })) });
    app.use(i18n).mount(host);
    await nextTick();
    return state;
}

const tick = async (...positions: number[]) => {
    for (const position of positions) {
        present(findAll('[role="checkbox"]', host)[position]).click();
        await settle();
    }
};

const press = async (label: string) => {
    present(findAll('button', host).find((button) => label === (button.getAttribute('aria-label') ?? textOf(button)))).click();
    await settle();
};

const expectFocus = (selector: string) => {
    expect(document.activeElement).toBe(host.querySelector(selector));
    expect(host.querySelectorAll('[role="checkbox"][aria-checked="true"]')).toHaveLength(0);
};

const labels = (state: Grouped) => state.lines.map(({ productId }) => productId);

describe('SupplierOrderLines focus', () => {
    it('goes to the price of a new group', async () => {
        const state = await mount([line('a'), line('b')]);
        await tick(0, 1);
        await press('purchasing.form.group.new');
        expectFocus(`[data-group-price="${present(state.groups[0]).id}"] input`);
    });

    it('goes to the price of the group that lines join', async () => {
        await mount([line('a', 'g'), line('b')], [{ id: 'g', price: null }]);
        await tick(1);
        await press('purchasing.form.group.addTo');
        expectFocus('[data-group-price="g"] input');
    });

    it('goes to the price of the first released line, at its new place', async () => {
        const state = await mount([line('a', 'g'), line('b', 'g'), line('c')], [{ id: 'g', price: null }]);
        await tick(0);
        await press('purchasing.form.group.release');
        expect(labels(state)).toEqual(['b', 'a', 'c']);
        expectFocus('[data-line-price="1"] input');
    });

    it('goes to the price of what was the first line of an undone group', async () => {
        const state = await mount([line('a', 'g'), line('b', 'h'), line('c')], [{ id: 'g', price: null }, { id: 'h', price: null }]);
        await tick(2);
        await press('purchasing.form.group.ungroup');
        expect(labels(state)).toEqual(['b', 'a', 'c']);
        expectFocus('[data-line-price="1"] input');
    });
});
