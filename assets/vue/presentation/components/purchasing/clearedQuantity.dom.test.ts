import { createApp, defineComponent, h, nextTick, type Component } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryLinesAdd from './CategoryLinesAdd.vue';
import ProductLineAdd from './ProductLineAdd.vue';
import OrderLinePicker from '../orders/OrderLinePicker.vue';
import { find, withText } from '../../domHarness.ts';
import { aCategory, aProduct } from '../../recordsHarness.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));
vi.mock('../ui/BaseNumberField.vue', () => ({
    default: defineComponent({
        emits: ['update:modelValue'],
        setup: (_, { emit }) => () => h('button', { type: 'button', 'data-test': 'clear', onClick: () => emit('update:modelValue', undefined) }),
    }),
}));
vi.mock('../ui/BaseSelect.vue', () => ({
    default: defineComponent({
        emits: ['update:modelValue'],
        setup: (_, { emit }) => () => h('button', { type: 'button', 'data-test': 'choose', onClick: () => emit('update:modelValue', 'c') }),
    }),
}));
vi.mock('../products/ProductPicker.vue', () => ({
    default: defineComponent({
        emits: ['update:modelValue'],
        setup: (_, { emit, expose, slots }) => {
            expose({ validate: () => true });
            return () => h('div', [h('button', { type: 'button', 'data-test': 'choose', onClick: () => emit('update:modelValue', 'p') }), slots['default']?.()]);
        },
    }),
}));

let host: HTMLElement;

afterEach(() => host.remove());

async function mount(component: Component, props: Record<string, unknown>) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(component, props) }).use(i18n).mount(host);
    await nextTick();
}

const click = async (element: HTMLElement) => {
    element.click();
    await nextTick();
};

const products = [aProduct({ id: 'p', categoryId: 'c', activeVariants: [] })];

describe('a line added after the quantity was cleared', () => {
    it('counts one unit on an order', async () => {
        const onAdd = vi.fn();
        await mount(OrderLinePicker, { products, onAdd });

        await click(find('[data-test="clear"]', host));
        await click(withText(host.querySelectorAll('button'), 'common.add'));

        expect(onAdd).toHaveBeenCalledWith(expect.objectContaining({ quantity: 1 }));
    });

    it('counts one unit of a product on a supplier order', async () => {
        const onAdd = vi.fn();
        await mount(ProductLineAdd, { products, onAdd });

        await click(find('[data-test="choose"]', host));
        await click(find('[data-test="clear"]', host));
        await click(find('.product-line-add__add', host));

        expect(onAdd).toHaveBeenCalledWith(expect.objectContaining({ lines: [expect.objectContaining({ quantity: 1 })] }));
    });

    it('counts one unit of each product of a category', async () => {
        const onAdd = vi.fn();
        await mount(CategoryLinesAdd, { products, categories: [aCategory({ id: 'c' })], onAdd });

        await click(find('[data-test="choose"]', host));
        await click(find('[data-test="clear"]', host));
        await click(find('.category-lines-add__add', host));

        expect(onAdd).toHaveBeenCalledWith(expect.objectContaining({ lines: [expect.objectContaining({ quantity: 1 })] }));
    });
});
