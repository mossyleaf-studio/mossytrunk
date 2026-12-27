import type { DiscountCondition, DiscountRule, DiscountRulePayload, RuleAction } from './discountRule.ts';
import { fromCents, toBasisPoints, toCents, type Cents } from './cents.ts';

export interface RuleForm {
    name: string;
    manual: boolean;
    conditions: DiscountCondition[];
    actionKind: string;
    amount: Cents | null;
    percent: number | null | undefined;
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
    amount: rule.action.kind === 'percentOff' ? null : toCents(fromCents(rule.action.value)),
    percent: rule.action.kind === 'percentOff' ? rule.action.value / 100 : null,
    startsOn: rule.startsOn ?? '',
    endsOn: rule.endsOn ?? '',
});

export const actionOf = (form: RuleForm): RuleAction => ({
    kind: form.actionKind,
    value: form.actionKind === 'percentOff' ? toBasisPoints(form.percent ?? 0) : (form.amount ?? 0),
});

export const toPayload = (form: RuleForm): DiscountRulePayload => ({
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
