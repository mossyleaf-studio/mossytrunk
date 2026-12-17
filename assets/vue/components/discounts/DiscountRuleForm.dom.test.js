import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DiscountRuleForm from './DiscountRuleForm.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

const rule = {
    name: 'Trio',
    manual: false,
    conditions: [1, 2, 3].map((quantity) => ({ quantity, targets: [{ kind: 'type', id: '', variant: null, collectionId: null }] })),
    action: { kind: 'fixedPrice', value: 1000 },
    startsOn: null,
    endsOn: null,
};

let host;

const mountForm = async () => {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    const props = { rule, products: [], types: [], submit: async () => {} };
    createApp({ render: () => h(TooltipProvider, null, () => h(DiscountRuleForm, props)) }).use(i18n).mount(host);
    await nextTick();
};

const rows = () => [...host.querySelectorAll('.condition-editor')];
const quantities = () => rows().map((row) => row.querySelector('input').value);

afterEach(() => host.remove());

describe('DiscountRuleForm conditions', () => {
    it('keeps the other conditions mounted with their state when the middle one is removed', async () => {
        await mountForm();
        const [first, middle, last] = rows();
        expect(quantities()).toEqual(['1', '2', '3']);

        middle.querySelector('.condition-editor__remove').click();
        await nextTick();

        expect(rows()).toHaveLength(2);
        expect(rows()[0]).toBe(first);
        expect(rows()[1]).toBe(last);
        expect(quantities()).toEqual(['1', '3']);
    });
});
