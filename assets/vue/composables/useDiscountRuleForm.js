import { computed, reactive } from 'vue';
import { toBasisPoints } from './cents.ts';
import { pricingDay, regularPrice, savingOn } from './useRulePrice.js';

export const emptyTarget = () => ({ kind: 'type', id: '', variant: '', collectionId: '' });
export const emptyCondition = () => ({ quantity: 1, targets: [emptyTarget()] });
export const emptyForm = () => ({ name: '', manual: false, conditions: [emptyCondition()], actionKind: 'fixedPrice', amount: null, percent: null, startsOn: '', endsOn: '' });

export const fromRule = (rule) => ({
    name: rule.name,
    manual: rule.manual,
    conditions: rule.manual ? [emptyCondition()] : rule.conditions.map(({ quantity, targets }) => ({ quantity, targets: targets.map(({ kind, id, variant, collectionId }) => ({ kind, id, variant: variant ?? '', collectionId: collectionId ?? '' })) })),
    actionKind: rule.action.kind,
    amount: rule.action.kind === 'percentOff' ? null : rule.action.value,
    percent: rule.action.kind === 'percentOff' ? rule.action.value / 100 : null,
    startsOn: rule.startsOn ?? '',
    endsOn: rule.endsOn ?? '',
});

export const actionOf = (form) => ({
    kind: form.actionKind,
    value: form.actionKind === 'percentOff' ? toBasisPoints(form.percent ?? 0) : (form.amount ?? 0),
});

export const toPayload = (form) => ({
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

export const conditionError = (errors, index) => errors[`conditions[${index}].quantity`] ?? errors[`conditions[${index}].targets`];
export const targetError = (errors, index, position) => ['id', 'variant', 'collectionId'].map((field) => errors[`conditions[${index}].targets[${position}].${field}`]).find(Boolean);

export function useDiscountRuleForm(rule, products) {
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
            customer: {
                min: regular.min - savingOn(regular.min, action.value),
                max: regular.max - savingOn(regular.max, action.value),
            },
        };
    });

    return { form, action, pricing, reset: () => Object.assign(form, emptyForm()) };
}
