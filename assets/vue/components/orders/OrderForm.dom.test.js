import { createApp, defineComponent, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import OrderForm from './OrderForm.vue';
import { nowForInput } from '../../composables/useDate.ts';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));
vi.mock('../ui/BaseSelect.vue', () => ({
    default: defineComponent({
        props: { modelValue: { type: String, default: '' }, options: { type: Array, required: true } },
        emits: ['update:modelValue'],
        setup: (props, { emit, attrs }) => () => h('select', {
            'aria-label': attrs['aria-label'],
            value: props.modelValue,
            onChange: (event) => emit('update:modelValue', event.target.value),
        }, [h('option', { value: '' }), ...props.options.map((option) => h('option', { value: option.value, selected: option.value === props.modelValue }, option.label))]),
    }),
}));

const today = nowForInput().slice(0, 10);
const covering = { id: 'covering', name: 'Covering', startDate: today, endDate: today };
const other = { id: 'other', name: 'Other', startDate: '2000-01-01', endDate: '2000-01-02' };
const channels = [
    { id: 'market', name: 'Market', main: true, kind: 'market' },
    { id: 'shop', name: 'Shop', main: false, kind: 'online' },
];

let host;
let events;

const mountForm = async () => {
    host = document.createElement('div');
    document.body.append(host);
    events = ref([covering, other]);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({
        render: () => h(TooltipProvider, null, () => h(OrderForm, { products: [], channels, events: events.value, submit: async () => ({}) })),
    }).use(i18n).mount(host);
    await nextTick();
};

const select = (label) => host.querySelector(`select[aria-label="${label}"]`);
const choose = async (label, value) => {
    const element = select(label);
    element.value = value;
    element.dispatchEvent(new Event('change'));
    await nextTick();
};

afterEach(() => host.remove());

describe('OrderForm event', () => {
    it('suggests the event covering the date', async () => {
        await mountForm();
        expect(select('orders.form.event').value).toBe('covering');
    });

    it('keeps the chosen event when the events are reloaded with the same content', async () => {
        await mountForm();
        await choose('orders.form.event', 'other');

        events.value = [{ ...covering }, { ...other }];
        await nextTick();

        expect(select('orders.form.event').value).toBe('other');
    });

    it('suggests the covering event again when the channel changes back to a market', async () => {
        await mountForm();
        await choose('orders.form.event', 'other');
        await choose('orders.form.channel', 'shop');
        expect(select('orders.form.event')).toBeNull();

        await choose('orders.form.channel', 'market');

        expect(select('orders.form.event').value).toBe('covering');
    });

    it('suggests an event once the events load after the form opened', async () => {
        await mountForm();
        events.value = [];
        await nextTick();
        expect(select('orders.form.event').value).toBe('');

        events.value = [covering, other];
        await nextTick();

        expect(select('orders.form.event').value).toBe('covering');
    });
});
