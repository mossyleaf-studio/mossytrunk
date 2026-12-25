import { equally, proportionally } from './cents.ts';
import { present } from './present.ts';

export function landedCosts(lines: { totalPrice?: number | null }[], discount?: number | null, deliveryFees?: number | null): number[] {
    if (lines.length === 0) return [];
    const prices = lines.map((line) => line.totalPrice ?? 0);
    const discounts = proportionally(discount ?? 0, prices);
    const fees = equally(deliveryFees ?? 0, lines.length);
    return prices.map((price, index) => price - present(discounts[index]) + present(fees[index]));
}

export const lineLabel = (product: { displayName: string }, variant?: string | null): string => (variant ? `${product.displayName} — ${variant}` : product.displayName);
