import { t } from '../i18n/index.js';
import type { Product } from '../types/product';
import { describeAction } from './useRulePrice.ts';

export interface DiscountTarget {
    kind: 'category' | 'format' | 'product';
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
    formats?: { id: string; name: string }[];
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

export const formatsOf = (categories: TargetCategory[]) => categories.flatMap((category) => (category.formats ?? [])
    .map((format) => ({ id: format.id, name: `${category.name} · ${format.name}`, category })));
const categoryOf = (target: DiscountTarget, categories: TargetCategory[]) => (target.kind === 'format'
    ? formatsOf(categories).find((format) => format.id === target.id)?.category
    : categories.find((category) => category.id === target.id));
const productOf = (target: DiscountTarget, products: Product[]) => products.find((product) => product.id === target.id);

export function targetLabel(target: DiscountTarget, categories: TargetCategory[], products: Product[]): string {
    const subject = {
        category: () => categoryOf(target, categories)?.name,
        format: () => formatsOf(categories).find((format) => format.id === target.id)?.name,
        product: () => productOf(target, products)?.displayName,
    }[target.kind];
    const name = subject() ?? target.name ?? '';
    const collection = target.collectionId
        ? products.find((product) => product.collectionId === target.collectionId)?.collectionName ?? target.collectionName
        : null;
    return [name, collection, target.variant].filter(Boolean).join(' · ');
}

export function targetColor(target: DiscountTarget, categories: TargetCategory[], products: Product[]): string | null {
    const category = target.kind === 'product'
        ? categories.find((candidate) => candidate.id === productOf(target, products)?.categoryId)
        : categoryOf(target, categories);
    return category?.color ?? null;
}

export function precisionOf(target: DiscountTarget, categories: TargetCategory[], products: Product[]) {
    const chosen = target.variant ? [target.variant] : [];
    if (target.kind === 'product') {
        const variants = [...(productOf(target, products)?.activeVariants ?? []), ...chosen];
        return { collections: [] as [string, string][], variants: [...new Set(variants)] };
    }
    const category = categoryOf(target, categories);
    const held = (product: Product) => (target.kind === 'format' ? product.formatId : product.categoryId) === target.id;
    const collections = [...new Map(products
        .filter((product) => held(product) && product.collectionId)
        .map((product): [string, string] => [product.collectionId as string, product.collectionName as string])).entries()];
    const variants = target.kind === 'format' ? [] : (category?.variants ?? []).filter((variant) => variant === target.variant || !category?.archivedVariants.includes(variant));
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
