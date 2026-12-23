import { t } from '../i18n/index.js';
import type { Product } from '../types/product.ts';
import type { DiscountTarget, RuleAction } from './discountTargets.ts';
import { prorate } from './cents.ts';
import { formatCents, formatPercent, formatSignedCents } from './useMoney.ts';
import { formatDate, localDay } from './useDate.ts';
import { sameVariant } from './useVariantStock.ts';

type PricedProduct = Pick<Product, 'id' | 'categoryId' | 'collectionId' | 'variants' | 'formatId'> & { sellingPrice: number; priceHistory?: { price: number; sinceDay: string }[] };
type PricedTarget = { kind: string; id: string } & Partial<Pick<DiscountTarget, 'variant' | 'collectionId'>>;
type PricedCondition = { quantity: number | string | null; targets: PricedTarget[] };

const offers = (product: PricedProduct, variant?: string | null) => !variant || product.variants.some((candidate) => sameVariant(candidate, variant));
const targets = (product: PricedProduct, target: PricedTarget) => (target.kind === 'product'
    ? product.id === target.id
    : (target.kind === 'format' ? product.formatId : product.categoryId) === target.id && (!target.collectionId || product.collectionId === target.collectionId));
const chosen = (condition: PricedCondition) => condition.targets.filter((target) => target.id);

export function pricingDay(startsOn?: string | null, endsOn?: string | null, today = localDay()): string | null {
    if (endsOn && endsOn < today) return endsOn;
    if (startsOn && startsOn > today) return startsOn;
    return null;
}

export function priceAt(product: PricedProduct, day: string | null): number {
    const history = product.priceHistory ?? [];
    if (!day || history.length === 0) return product.sellingPrice;
    let price = history[0].price;
    for (const change of history) {
        if (change.sinceDay > day) break;
        price = change.price;
    }
    return price;
}

const matching = (products: PricedProduct[], condition: PricedCondition, day: string | null) => products
    .filter((product) => chosen(condition).some((target) => targets(product, target) && offers(product, target.variant)))
    .map((product) => priceAt(product, day));

export function regularPrice(products: PricedProduct[], conditions: PricedCondition[], day: string | null = null): { min: number; max: number } | null {
    let min = 0;
    let max = 0;
    for (const condition of conditions) {
        const prices = matching(products, condition, day);
        if (chosen(condition).length === 0 || prices.length === 0 || !condition.quantity) {
            return null;
        }
        min += Math.min(...prices) * Number(condition.quantity);
        max += Math.max(...prices) * Number(condition.quantity);
    }
    return conditions.length ? { min, max } : null;
}

export function savingOn(regular: number, action: RuleAction): number {
    if (!action.value) {
        return 0;
    }
    if (action.kind === 'fixedPrice') {
        return Math.max(0, regular - action.value);
    }
    if (action.kind === 'amountOff') {
        return Math.min(action.value, regular);
    }
    return prorate(regular, action.value, 10000);
}

export function describeRange({ min, max }: { min: number; max: number }): string {
    return min === max ? formatCents(min) : t('discounts.range', { min: formatCents(min), max: formatCents(max) });
}

export function describePeriod(startsOn: string | null | undefined, endsOn: string | null | undefined, alwaysKey = 'discounts.list.always') {
    if (startsOn && endsOn) {
        return t('discounts.list.between', { start: formatDate(startsOn), end: formatDate(endsOn) });
    }
    if (startsOn) {
        return t('discounts.list.from', { start: formatDate(startsOn) });
    }
    return endsOn ? t('discounts.list.until', { end: formatDate(endsOn) }) : t(alwaysKey);
}

export function describeAction(action: RuleAction): string {
    if (action.kind === 'fixedPrice') {
        return t('discounts.action.fixedPrice', { price: formatCents(action.value) });
    }
    if (action.kind === 'amountOff') {
        return formatSignedCents(-action.value);
    }
    return formatPercent(-action.value / 10_000, 2);
}
