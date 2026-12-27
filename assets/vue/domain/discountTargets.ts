import type { ProductChoice } from './product.ts';
import type { DiscountTarget } from './discountRule.ts';
import { isCombination, partsOf } from './variantLabel.ts';

export interface TargetCategory {
    id: string;
    name: string;
    color: string | null;
    archived: boolean;
    variants: string[];
    archivedVariants: string[];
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

export const categoryOf = (target: Pick<DiscountTarget, 'id'>, categories: TargetCategory[]) => categories.find((category) => category.id === target.id);
export const productOf = (target: Pick<DiscountTarget, 'id'>, products: ProductChoice[]) => products.find((product) => product.id === target.id);

export function precisionOf(target: DiscountTarget, categories: TargetCategory[], products: ProductChoice[]) {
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
