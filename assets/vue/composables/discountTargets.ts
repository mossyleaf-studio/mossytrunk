import { t } from '../i18n/index.js';
import type { Product } from '../types/product';
import { describeAction } from './useRulePrice.ts';
import { isCombination, partsOf } from './variantLabel.ts';

export interface DiscountTarget {
    kind: 'category' | 'product';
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

export interface TargetCategory {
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

const categoryOf = (target: DiscountTarget, categories: TargetCategory[]) => categories.find((category) => category.id === target.id);
const productOf = (target: DiscountTarget, products: Product[]) => products.find((product) => product.id === target.id);

export function targetLabel(target: DiscountTarget, categories: TargetCategory[], products: Product[]): string {
    const name = (target.kind === 'category' ? categoryOf(target, categories)?.name : productOf(target, products)?.displayName) ?? target.name ?? '';
    const collection = target.collectionId
        ? products.find((product) => product.collectionId === target.collectionId)?.collectionName ?? target.collectionName
        : null;
    return [name, collection, target.variant].filter(Boolean).join(' · ');
}

export function targetColor(target: DiscountTarget, categories: TargetCategory[], products: Product[]): string | null {
    const categoryId = target.kind === 'category' ? target.id : productOf(target, products)?.categoryId;
    return categories.find((category) => category.id === categoryId)?.color ?? null;
}

export function precisionOf(target: DiscountTarget, categories: TargetCategory[], products: Product[]) {
    const chosen = target.variant ? [target.variant] : [];
    if (target.kind === 'product') {
        const active = productOf(target, products)?.activeVariants ?? [];
        const formats = partsOf(active.filter(isCombination), [], 0);
        const variants = [...formats, ...active, ...chosen];
        return { collections: [] as [string, string][], variants: [...new Set(variants)] };
    }
    const category = categoryOf(target, categories);
    const collections = [...new Map(products
        .filter((product) => product.categoryId === target.id && product.collectionId)
        .map((product): [string, string] => [product.collectionId as string, product.collectionName as string])).entries()];
    const combinations = products
        .filter((product) => product.categoryId === target.id)
        .flatMap((product) => product.activeVariants)
        .filter(isCombination);
    const offered = (category?.variants ?? []).filter((variant) => variant === target.variant || !category?.archivedVariants.includes(variant));
    const variants = [...new Set([...offered, ...combinations, ...(isCombination(target.variant) ? chosen : [])])];
    return { collections, variants };
}

const complete = (rule: RuleDraft) => rule.action.value > 0
    && (rule.manual || rule.conditions.every((condition) => Number(condition.quantity) >= 1 && condition.targets.length > 0));

export function describeRule(rule: RuleDraft, categories: TargetCategory[], products: Product[]): string | null {
    if (!complete(rule)) return null;
    const subject = rule.manual
        ? t('discounts.form.wholeOrder')
        : rule.conditions
            .map(({ quantity, targets }) => `${quantity} ${targets.map((target) => targetLabel(target, categories, products)).join(` ${t('discounts.list.or')} `)}`)
            .join(` ${t('discounts.form.and')} `);
    return `${subject} → ${describeAction(rule.action)}`;
}
