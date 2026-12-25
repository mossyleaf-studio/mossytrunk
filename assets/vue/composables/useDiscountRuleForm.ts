import { computed, reactive } from 'vue';
import type { DiscountRule } from '../domain/discountRule.ts';
import type { Product } from '../domain/product.ts';
import { toBasisPoints } from '../domain/cents.ts';
import type { DiscountCondition } from './discountTargets.ts';
import type { RuleAction } from '../domain/discountRule.ts';
import { pricingDay, regularPrice, savingOn } from './useRulePrice.ts';

export interface RuleForm {
    name: string;
    manual: boolean;
    conditions: DiscountCondition[];
    actionKind: string;
    amount: number | null;
    percent: number | null;
    startsOn: string;
    endsOn: string;
}

export const emptyCondition = (): DiscountCondition => ({ quantity: 1, targets: [] });
export const emptyForm = (): RuleForm => ({ name: '', manual: false, conditions: [emptyCondition()], actionKind: 'fixedPrice', amount: null, percent: null, startsOn: '', endsOn: '' });

export const fromRule = (rule: DiscountRule): RuleForm => ({
    name: rule.name,
    manual: rule.manual,
    conditions: rule.manual ? [emptyCondition()] : rule.conditions.map(({ quantity, targets }) => ({ quantity, targets: targets.map(({ kind, id, variant, collectionId, name, collectionName }) => ({ kind, id, variant: variant ?? '', collectionId: collectionId ?? '', name, collectionName })) })),
    actionKind: rule.action.kind,
    amount: rule.action.kind === 'percentOff' ? null : rule.action.value,
    percent: rule.action.kind === 'percentOff' ? rule.action.value / 100 : null,
    startsOn: rule.startsOn ?? '',
    endsOn: rule.endsOn ?? '',
});

export const actionOf = (form: RuleForm): RuleAction => ({
    kind: form.actionKind,
    value: form.actionKind === 'percentOff' ? toBasisPoints(form.percent ?? 0) : (form.amount ?? 0),
});

export const toPayload = (form: RuleForm) => ({
    name: form.name,
    manual: form.manual,
    conditions: form.manual ? [] : form.conditions.map((condition) => ({
        quantity: Number(condition.quantity) || 0,
        targets: condition.targets.map((target) => ({ kind: target.kind, id: target.id, variant: target.variant || null, collectionId: target.collectionId || null })),
    })),
    action: actionOf(form),
    startsOn: form.startsOn || null,
    endsOn: form.endsOn || null,
});

export const conditionError = (errors: Record<string, string>, index: number) => errors[`conditions[${index}].quantity`] ?? errors[`conditions[${index}].targets`];
export const targetError = (errors: Record<string, string>, index: number, position: number) => ['id', 'variant', 'collectionId'].map((field) => errors[`conditions[${index}].targets[${position}].${field}`]).find(Boolean);

export function useDiscountRuleForm(rule: DiscountRule | null | undefined, products: () => Product[]) {
    const form = reactive(rule ? fromRule(rule) : emptyForm());
    const action = computed(() => actionOf(form));

    const pricing = computed(() => {
        if (form.manual) {
            return null;
        }
        const day = pricingDay(form.startsOn, form.endsOn);
        const regular = regularPrice(products(), form.conditions, day);
        if (!regular) {
            return null;
        }
        return {
            day,
            regular,
            saving: {
                min: savingOn(regular.min, action.value),
                max: savingOn(regular.max, action.value),
            },
        };
    });

    return { form, action, pricing, reset: () => Object.assign(form, emptyForm()) };
}
