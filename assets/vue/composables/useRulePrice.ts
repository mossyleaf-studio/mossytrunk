import { t } from '../i18n/index.js';
import type { Product, ProductFormat } from '../domain/product.ts';
import type { DiscountTarget, RuleAction } from '../domain/discountRule.ts';
import { prorate } from '../domain/cents.ts';
import { formatCents, formatPercent, formatSignedCents } from '../i18n/useMoney.ts';
import { localDay } from '../domain/days.ts';
import { formatDate } from '../i18n/useDate.ts';
import { hasFormat } from '../domain/variantLabel.ts';
import { sameVariant } from '../domain/variantLabel.ts';

type PricedProduct = Pick<Product, 'id' | 'categoryId' | 'collectionId' | 'variants'> & { sellingPrice: number; priceHistory?: { price: number; sinceDay: string; format?: string | null }[]; formats?: ProductFormat[] };
type PricedTarget = { kind: string; id: string } & Partial<Pick<DiscountTarget, 'variant' | 'collectionId'>>;
type PricedCondition = { quantity: number | string | null; targets: PricedTarget[] };

const offers = (product: PricedProduct, variant?: string | null) => !variant || product.variants.some((candidate) => hasFormat(candidate, variant));
const targets = (product: PricedProduct, target: PricedTarget) => (target.kind === 'category'
    ? product.categoryId === target.id && (!target.collectionId || product.collectionId === target.collectionId)
    : product.id === target.id);
const chosen = (condition: PricedCondition) => condition.targets.filter((target) => target.id);

export function pricingDay(startsOn?: string | null, endsOn?: string | null, today = localDay()): string | null {
    if (endsOn && endsOn < today) return endsOn;
    if (startsOn && startsOn > today) return startsOn;
    return null;
}

export function priceAt(product: PricedProduct, day: string | null, format: ProductFormat | null = null): number {
    const history = (product.priceHistory ?? []).filter((change) => (format ? sameVariant(change.format ?? '', format.name) : !change.format));
    if (!day || history.length === 0) return format?.price ?? product.sellingPrice;
    let price = history[0].price;
    for (const change of history) {
        if (change.sinceDay > day) break;
        price = change.price;
    }
    return price;
}

const formatsSold = (product: PricedProduct, variant?: string | null): (ProductFormat | null)[] => {
    const formats = product.formats ?? [];
    const named = formats.filter((format) => !variant || hasFormat(variant, format.name));
    if (formats.length === 0) return [null];
    return named.length ? named : formats;
};

const matching = (products: PricedProduct[], condition: PricedCondition, day: string | null) => products
    .flatMap((product) => chosen(condition)
        .filter((target) => targets(product, target) && offers(product, target.variant))
        .flatMap((target) => formatsSold(product, target.variant).map((format) => priceAt(product, day, format))));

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
