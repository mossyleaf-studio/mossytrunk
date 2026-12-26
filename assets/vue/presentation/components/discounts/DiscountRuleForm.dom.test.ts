import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DiscountRuleForm from './DiscountRuleForm.vue';
import { field, find, findAll } from '../../domHarness.ts';
import type { DiscountRule, DiscountRuleTarget } from '../../../domain/discountRule.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const categories = [{ id: 't1', name: 'Print', color: null, archived: false, variants: [], archivedVariants: [] }];

const target = (id: string, name = ''): DiscountRuleTarget => ({ kind: 'category', id, name, variant: null, collectionId: null, collectionName: null });

const rule: DiscountRule = {
    id: 'r1',
    status: 'active',
    name: 'Trio',
    manual: false,
    conditions: [1, 2, 3].map((quantity) => ({ quantity, targets: [target('t1')] })),
    action: { kind: 'fixedPrice', value: 1000 },
    startsOn: null,
    endsOn: null,
};

let host: HTMLElement;

const mountForm = async (props: Partial<InstanceType<typeof DiscountRuleForm>['$props']> = {}) => {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(DiscountRuleForm, { products: [], categories, submit: async () => {}, rule, ...props })) }).use(i18n).mount(host);
    await nextTick();
};

const rows = () => findAll('.condition-editor', host);
const quantities = () => rows().map((row) => field('input', row).value);

afterEach(() => host.remove());

const rejection = (fieldErrors: Record<string, string>) => Object.assign(new Error('refused'), { fieldErrors });

describe('DiscountRuleForm conditions', () => {
    it('keeps the other conditions mounted with their state when the middle one is removed', async () => {
        await mountForm();
        const [first, middle, last] = rows();
        expect(quantities()).toEqual(['1', '2', '3']);

        find('.condition-editor__remove', present(middle)).click();
        await nextTick();

        expect(rows()).toHaveLength(2);
        expect(rows()[0]).toBe(first);
        expect(rows()[1]).toBe(last);
        expect(quantities()).toEqual(['1', '3']);
    });

    it('colours the chip of a refused target and says why under the field', async () => {
        const twoTargets = { ...rule, conditions: [{ quantity: 1, targets: [target('t1'), target('t2', 'Ancien')] }] };
        const submit = async () => { throw rejection({ 'conditions[0].targets[1].id': 'Type inconnu' }); };
        await mountForm({ rule: twoTargets, submit });

        find('form', host).dispatchEvent(new Event('submit', { cancelable: true }));
        await new Promise((resolve) => setTimeout(resolve));

        const chips = findAll('.target-chip', host);
        expect(chips.map((chip) => chip.classList.contains('target-chip--invalid'))).toEqual([false, true]);
        expect(present(chips[1]).textContent).toContain('Ancien');
        expect(find('.condition-editor [role="alert"]', host).textContent).toBe('Type inconnu');
    });
});
