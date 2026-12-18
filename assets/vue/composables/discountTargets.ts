import { t } from '../i18n/index.js';
import type { Product } from '../types/product';
import { describeAction } from './useRulePrice.ts';

export interface DiscountTarget {
    kind: 'type' | 'product';
    id: string;
    variant: string;
    collectionId: string;
    name?: string;
    collectionName?: string | null;
}

export interface DiscountCondition {
    quantity: number | string | null;
    targets: DiscountTarget[];
}

export interface TargetType {
    id: string;
    name: string;
    color: string | null;
    archived: boolean;
    variants: string[];
    archivedVariants: string[];
}

export interface RuleAction {
    kind: string;
    value: number;
}

export interface RuleDraft {
    manual: boolean;
    conditions: DiscountCondition[];
    action: RuleAction;
}

export const targetKey = (target: Pick<DiscountTarget, 'kind' | 'id'>): string => `${target.kind}:${target.id}`;

export function pickTargets(targets: DiscountTarget[], keys: string[]): DiscountTarget[] {
    const wanted = new Set(keys);
    const held = new Set(targets.map(targetKey));
    const added = keys.filter((key) => !held.has(key)).map((key): DiscountTarget => {
        const split = key.indexOf(':');
        return { kind: key.slice(0, split) as DiscountTarget['kind'], id: key.slice(split + 1), variant: '', collectionId: '' };
    });
    return [...targets.filter((target) => wanted.has(targetKey(target))), ...added];
}

const typeOf = (target: DiscountTarget, types: TargetType[]) => types.find((type) => type.id === target.id);
const productOf = (target: DiscountTarget, products: Product[]) => products.find((product) => product.id === target.id);

export function targetLabel(target: DiscountTarget, types: TargetType[], products: Product[]): string {
    const name = (target.kind === 'type' ? typeOf(target, types)?.name : productOf(target, products)?.displayName) ?? target.name ?? '';
    const collection = target.collectionId
        ? products.find((product) => product.collectionId === target.collectionId)?.collectionName ?? target.collectionName
        : null;
    return [name, collection, target.variant].filter(Boolean).join(' · ');
}

export function targetColor(target: DiscountTarget, types: TargetType[], products: Product[]): string | null {
    const typeId = target.kind === 'type' ? target.id : productOf(target, products)?.typeId;
    return types.find((type) => type.id === typeId)?.color ?? null;
}

export function precisionOf(target: DiscountTarget, types: TargetType[], products: Product[]) {
    const chosen = target.variant ? [target.variant] : [];
    if (target.kind === 'product') {
        const variants = [...(productOf(target, products)?.activeVariants ?? []), ...chosen];
        return { collections: [] as [string, string][], variants: [...new Set(variants)] };
    }
    const type = typeOf(target, types);
    const collections = [...new Map(products
        .filter((product) => product.typeId === target.id && product.collectionId)
        .map((product): [string, string] => [product.collectionId as string, product.collectionName as string])).entries()];
    const variants = (type?.variants ?? []).filter((variant) => variant === target.variant || !type?.archivedVariants.includes(variant));
    return { collections, variants };
}

const complete = (rule: RuleDraft) => rule.action.value > 0
    && (rule.manual || rule.conditions.every((condition) => Number(condition.quantity) >= 1 && condition.targets.length > 0));

export function describeRule(rule: RuleDraft, types: TargetType[], products: Product[]): string | null {
    if (!complete(rule)) return null;
    const subject = rule.manual
        ? t('discounts.form.wholeOrder')
        : rule.conditions
            .map(({ quantity, targets }) => `${quantity} ${targets.map((target) => targetLabel(target, types, products)).join(` ${t('discounts.list.or')} `)}`)
            .join(` ${t('discounts.form.and')} `);
    return `${subject} → ${describeAction(rule.action)}`;
}
