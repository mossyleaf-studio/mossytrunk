import { roundHalfAwayFromZero } from './cents.ts';

export interface SoldTotals {
    orders: number;
    gross: number;
    revenue: number;
    discount: number;
    margin: number;
}

export const ratio = (part: number, whole: number): number | null => (whole ? part / whole : null);

const difference = (now: number | null, before: number | null): number | null => (now === null || before === null ? null : now - before);
const inCents = (value: number | null): number | null => (value === null ? null : roundHalfAwayFromZero(value));
const inPoints = (value: number | null): number | null => (value === null ? null : roundHalfAwayFromZero(value * 1000) / 10);

export function salesChanges(current: SoldTotals, previous: SoldTotals | null) {
    if (!previous) return null;
    return {
        margin: current.margin - previous.margin,
        marginRate: inPoints(difference(ratio(current.margin, current.revenue), ratio(previous.margin, previous.revenue))),
        revenue: current.revenue - previous.revenue,
        basket: inCents(difference(ratio(current.revenue, current.orders), ratio(previous.revenue, previous.orders))),
        discountShare: inPoints(difference(ratio(current.discount, current.gross), ratio(previous.discount, previous.gross))),
    };
}
