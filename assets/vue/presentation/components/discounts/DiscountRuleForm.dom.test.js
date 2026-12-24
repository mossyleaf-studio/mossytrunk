import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DiscountRuleForm from './DiscountRuleForm.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

const categories = [{ id: 't1', name: 'Print', color: null, archived: false, variants: [], archivedVariants: [] }];

const rule = {
    name: 'Trio',
    manual: false,
    conditions: [1, 2, 3].map((quantity) => ({ quantity, targets: [{ kind: 'category', id: 't1', variant: null, collectionId: null }] })),
    action: { kind: 'fixedPrice', value: 1000 },
    startsOn: null,
    endsOn: null,
};

let host;

const mountForm = async (props) => {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(DiscountRuleForm, { products: [], categories, submit: async () => {}, rule, ...props })) }).use(i18n).mount(host);
    await nextTick();
};

const rows = () => [...host.querySelectorAll('.condition-editor')];
const quantities = () => rows().map((row) => row.querySelector('input').value);

afterEach(() => host.remove());

const rejection = (fieldErrors) => Object.assign(new Error('refused'), { fieldErrors });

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

    it('colours the chip of a refused target and says why under the field', async () => {
        const twoTargets = { ...rule, conditions: [{ quantity: 1, targets: [{ kind: 'category', id: 't1' }, { kind: 'category', id: 't2', name: 'Ancien' }] }] };
        const submit = async () => { throw rejection({ 'conditions[0].targets[1].id': 'Type inconnu' }); };
        await mountForm({ rule: twoTargets, submit });

        host.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
        await new Promise((resolve) => setTimeout(resolve));

        const chips = [...host.querySelectorAll('.target-chip')];
        expect(chips.map((chip) => chip.classList.contains('target-chip--invalid'))).toEqual([false, true]);
        expect(chips[1].textContent).toContain('Ancien');
        expect(host.querySelector('.condition-editor [role="alert"]').textContent).toBe('Type inconnu');
    });
});
