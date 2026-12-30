import { defineComponent, h, nextTick } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { choose, covering, events, host, mountForm, other, select, selectShown } from './orderFormHarness.ts';
import { find, findAll, found } from '../../domHarness.ts';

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
vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));
vi.mock('../ui/BaseSelect.vue', () => ({
    default: defineComponent(
        (props: { modelValue?: string; options: { value: string; label: string }[] }, { emit, attrs }) => () => h('select', {
            'aria-label': attrs['aria-label'],
            value: props.modelValue ?? '',
            onChange: (event: Event) => emit('update:modelValue', found(event.target, HTMLSelectElement).value),
        }, [h('option', { value: '' }), ...props.options.map((option) => h('option', { value: option.value, selected: option.value === (props.modelValue ?? '') }, option.label))]),
        { props: { modelValue: { type: String, default: '' }, options: { type: Array, required: true } }, emits: ['update:modelValue'] },
    ),
}));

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
        expect(selectShown('orders.form.event')).toBeNull();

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
    const alerts = () => findAll('[role="alert"]', host).map((alert) => alert.textContent.trim());
    const add = () => find('[data-test="add"]', host).click();

    it('says why once, at the top, for the preview and the save, until a preview is accepted', async () => {
        query.mockRejectedValue(refused());
        const submit = vi.fn(async () => { throw refused(); });
        await mountForm(submit);
        add();
        await vi.waitFor(() => expect(alerts()).toEqual([refusal]));

        find('form', host).dispatchEvent(new Event('submit'));
        await vi.waitFor(() => expect(submit).toHaveBeenCalledOnce());
        await new Promise((resolve) => setTimeout(resolve));
        expect(alerts()).toEqual([refusal]);
        expect(find('output', host).textContent).toBe('1');
        expect(host.querySelector('.form-field--invalid')).toBeNull();

        query.mockResolvedValue({ discounts: [], subtotal: 0, total: 0 });
        add();
        await vi.waitFor(() => expect(alerts()).toEqual([]));
    });

    it('shows the refusal of the save when the preview was accepted', async () => {
        await mountForm(async () => { throw refused(); });
        add();
        find('form', host).dispatchEvent(new Event('submit'));

        await vi.waitFor(() => expect(alerts()).toEqual([refusal]));
    });

    it('keeps the focus where it is when a preview clears the refused lines', async () => {
        await mountForm(async () => { throw Object.assign(new Error('invalid'), { fieldErrors: { lines: refusal, note: 'too long' } }); });
        add();
        find('form', host).dispatchEvent(new Event('submit'));
        await vi.waitFor(() => expect(document.activeElement).toBe(host.querySelector('textarea')));

        select('orders.form.channel').focus();
        add();
        await vi.waitFor(() => expect(alerts()).toEqual(['ui.form.errorSummary', 'too long']));
        await new Promise((resolve) => setTimeout(resolve, 50));

        expect(document.activeElement).toBe(select('orders.form.channel'));
    });
});
