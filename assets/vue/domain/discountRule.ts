import type { Order } from './order.ts';

export interface DiscountRuleTarget {
    kind: 'category' | 'product';
    id: string;
    name: string;
    variant: string | null;
    collectionId: string | null;
    collectionName: string | null;
}

export interface DiscountRule {
    id: string;
    name: string;
    status: string;
    conditions: { quantity: number; targets: DiscountRuleTarget[] }[];
    action: { kind: string; value: number };
    startsOn: string | null;
    endsOn: string | null;
    manual: boolean;
}

export interface DiscountTarget {
    kind: 'category' | 'product';
    id: string;
    variant: string;
    collectionId: string;
    name?: string;
    collectionName?: string | null;
}

export interface RuleAction {
    kind: string;
    value: number;
}

export interface DiscountCondition {
    quantity: number | null | undefined;
    targets: DiscountTarget[];
}

export interface RuleDraft {
    manual: boolean;
    conditions: DiscountCondition[];
    action: RuleAction;
}

export interface DiscountRulePayload {
    name: string;
    manual: boolean;
    conditions: { quantity: number; targets: { kind: DiscountTarget['kind']; id: string; variant: string | null; collectionId: string | null }[] }[];
    action: RuleAction;
    startsOn: string | null;
    endsOn: string | null;
}

export const manualRulesOn = (rules: DiscountRule[], day: string): DiscountRule[] => rules.filter((rule) => rule.manual
    && (!rule.startsOn || rule.startsOn <= day)
    && (!rule.endsOn || day <= rule.endsOn));

export const offeredDiscounts = (rules: DiscountRule[], order: Pick<Order, 'placedAt' | 'discounts'>): DiscountRule[] => manualRulesOn(rules, order.placedAt.slice(0, 10))
    .filter((rule) => !order.discounts.some((discount) => discount.manual && discount.ruleId === rule.id));

export const currentRulesOf = (rules: DiscountRule[]): DiscountRule[] => rules.filter((rule) => rule.status !== 'expired');

export const pastRulesOf = (rules: DiscountRule[]): DiscountRule[] => rules
    .filter((rule) => rule.status === 'expired')
    .sort((a, b) => (b.endsOn ?? '').localeCompare(a.endsOn ?? ''));

export const isComplete = (rule: RuleDraft): boolean => rule.action.value > 0
    && (rule.manual || rule.conditions.every((condition) => Number(condition.quantity) >= 1 && condition.targets.length > 0));
