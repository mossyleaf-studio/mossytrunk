import type { Product } from '../../domain/product.ts';
import type { DiscountTarget, RuleAction, RuleDraft } from '../../domain/discountRule.ts';
import type { TargetCategory } from '../../domain/discountTargets.ts';
import { isComplete } from '../../domain/discountRule.ts';
import { categoryOf, productOf } from '../../domain/discountTargets.ts';
import { t } from '../../i18n/index.js';
import { formatCents, formatPercent, formatSignedCents } from '../../i18n/useMoney.ts';
import { formatDate } from '../../i18n/useDate.ts';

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

type ShownTarget = Pick<DiscountTarget, 'kind' | 'id' | 'name' | 'collectionName'> & { variant: string | null; collectionId: string | null };

export function targetLabel(target: ShownTarget, categories: TargetCategory[], products: Product[]): string {
    const name = (target.kind === 'category' ? categoryOf(target, categories)?.name : productOf(target, products)?.displayName) ?? target.name ?? '';
    const collection = target.collectionId
        ? products.find((product) => product.collectionId === target.collectionId)?.collectionName ?? target.collectionName
        : null;
    return [name, collection, target.variant].filter(Boolean).join(' · ');
}

export function targetColor(target: Pick<DiscountTarget, 'kind' | 'id'>, categories: TargetCategory[], products: Product[]): string | null {
    const categoryId = target.kind === 'category' ? target.id : productOf(target, products)?.categoryId;
    return categories.find((category) => category.id === categoryId)?.color ?? null;
}

export function describeRule(rule: RuleDraft, categories: TargetCategory[], products: Product[]): string | null {
    if (!isComplete(rule)) return null;
    const subject = rule.manual
        ? t('discounts.form.wholeOrder')
        : rule.conditions
            .map(({ quantity, targets }) => `${quantity} ${targets.map((target) => targetLabel(target, categories, products)).join(` ${t('discounts.list.or')} `)}`)
            .join(` ${t('discounts.form.and')} `);
    return `${subject} → ${describeAction(rule.action)}`;
}
