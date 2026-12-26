import { createApp, h, nextTick, ref, type Ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import OrderForm from './OrderForm.vue';
import { toCents } from '../../../domain/cents.ts';
import { nowForInput } from '../../../domain/days.ts';
import type { EventSummary } from '../../../domain/event.ts';
import type { PlacedOrder } from '../../../domain/order.ts';
import { found } from '../../domHarness.ts';
import { aChannel } from '../../recordsHarness.ts';

const event = (id: string, name: string, startDate: string, endDate: string): EventSummary => ({
    id,
    name,
    location: '',
    startDate,
    endDate,
    days: 1,
    expensesTotal: toCents(0),
    orderCount: 0,
    turnover: toCents(0),
    costOfGoods: toCents(0),
    urssaf: toCents(0),
    result: toCents(0),
    timing: 'ongoing',
    unexplainedUnits: 0,
});

const today = nowForInput().slice(0, 10);
export const covering = event('covering', 'Covering', today, today);
export const other = event('other', 'Other', '2000-01-01', '2000-01-02');
const channels = [aChannel({ id: 'market', name: 'Market', main: true }), aChannel({ id: 'shop', name: 'Shop', kind: 'online' })];

export let host: HTMLElement;
export let events: Ref<EventSummary[]>;

export const mountForm = async (submit: () => Promise<PlacedOrder> = async () => ({ id: 'o1', reference: 'CMD-1' })) => {
    host = document.createElement('div');
    document.body.append(host);
    events = ref([covering, other]);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({
        render: () => h(TooltipProvider, null, () => h(OrderForm, { products: [], channels, events: events.value, submit })),
    }).use(i18n).mount(host);
    await nextTick();
};

export const select = (label: string) => found(host.querySelector(`select[aria-label="${label}"]`), HTMLSelectElement);
export const selectShown = (label: string) => host.querySelector(`select[aria-label="${label}"]`);
export const choose = async (label: string, value: string) => {
    const element = select(label);
    element.value = value;
    element.dispatchEvent(new Event('change'));
    await nextTick();
};
