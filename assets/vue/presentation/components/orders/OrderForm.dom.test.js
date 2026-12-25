import { createApp, defineComponent, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import OrderForm from './OrderForm.vue';
import { nowForInput } from '../../../domain/days.ts';

const query = vi.hoisted(() => vi.fn(async () => ({ discounts: [], subtotal: 0, total: 0 })));
vi.mock('../../../infrastructure/useApi.ts', () => ({ useApi: () => ({ query }) }));
vi.mock('./OrderLinePicker.vue', () => ({
    default: defineComponent({
        emits: ['add'],
        setup: (props, { emit }) => () => h('button', { type: 'button', 'data-test': 'add', onClick: () => emit('add', { productId: `p${query.mock.calls.length}`, quantity: 1 }) }),
    }),
}));
vi.mock('./OrderDraftLines.vue', () => ({
    default: defineComponent({
        props: { lines: { type: Array, required: true } },
        setup: (props) => () => h('output', props.lines.length),
    }),
}));
vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));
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

const mountForm = async (submit = async () => ({})) => {
    host = document.createElement('div');
    document.body.append(host);
    events = ref([covering, other]);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({
        render: () => h(TooltipProvider, null, () => h(OrderForm, { products: [], channels, events: events.value, submit })),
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

describe('OrderForm refused lines', () => {
    const refusal = 'too many lines';
    const refused = () => Object.assign(new Error('invalid'), { fieldErrors: { lines: refusal } });
    const alerts = () => [...host.querySelectorAll('[role="alert"]')].map((alert) => alert.textContent.trim());
    const add = () => host.querySelector('[data-test="add"]').click();

    it('says why once, at the top, for the preview and the save, until a preview is accepted', async () => {
        query.mockRejectedValue(refused());
        await mountForm(async () => { throw refused(); });
        add();
        await vi.waitFor(() => expect(alerts()).toEqual([refusal]));

        host.querySelector('form').dispatchEvent(new Event('submit'));
        await vi.waitFor(() => expect(alerts()).toEqual([refusal]));
        expect(host.querySelector('output').textContent).toBe('1');
        expect(host.querySelector('.form-field--invalid')).toBeNull();

        query.mockResolvedValue({ discounts: [], subtotal: 0, total: 0 });
        add();
        await vi.waitFor(() => expect(alerts()).toEqual([]));
    });

    it('shows the refusal of the save when the preview was accepted', async () => {
        await mountForm(async () => { throw refused(); });
        add();
        host.querySelector('form').dispatchEvent(new Event('submit'));

        await vi.waitFor(() => expect(alerts()).toEqual([refusal]));
    });

    it('keeps the focus where it is when a preview clears the refused lines', async () => {
        query.mockResolvedValue({ discounts: [], subtotal: 0, total: 0 });
        await mountForm(async () => { throw Object.assign(new Error('invalid'), { fieldErrors: { lines: refusal, note: 'too long' } }); });
        add();
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await vi.waitFor(() => expect(document.activeElement).toBe(host.querySelector('textarea')));

        select('orders.form.channel').focus();
        add();
        await vi.waitFor(() => expect(alerts()).toEqual(['ui.form.errorSummary', 'too long']));
        await new Promise((resolve) => setTimeout(resolve, 50));

        expect(document.activeElement).toBe(select('orders.form.channel'));
    });
});
