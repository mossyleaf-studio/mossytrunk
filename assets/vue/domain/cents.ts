export const CURRENCY = 'EUR';

export type Cents = number & { readonly __brand: 'Cents' };

const asCents = (value: number): Cents => value as Cents;

export const roundHalfAwayFromZero = (value: number): number => Math.sign(value) * Math.round(Math.abs(value)) + 0;

export const toCents = (euros: number): Cents => asCents(roundHalfAwayFromZero(Number((euros * 100).toPrecision(12))));
export const toBasisPoints = (percent: number): number => toCents(percent);
export const fromCents = (cents: number): number => cents / 100;

export const prorate = (cents: number, part: number, whole: number): Cents => asCents(roundHalfAwayFromZero((cents * part) / whole));

export const RATE_PAR = 1_000_000;
export const inEuros = (cents: number, rate: number): Cents => prorate(cents, roundHalfAwayFromZero(rate * RATE_PAR), RATE_PAR);

export const sumCents = (amounts: Cents[], less: Cents[] = []): Cents => asCents(amounts.reduce<number>((sum, amount) => sum + amount, 0) - less.reduce<number>((sum, amount) => sum + amount, 0));

export function equally(amount: number, parts: number): Cents[] {
    const base = Math.floor(amount / parts);
    const left = amount - base * parts;
    return Array.from({ length: parts }, (_, index) => asCents(base + (index < left ? 1 : 0)));
}

export function proportionally(amount: number, weights: number[]): Cents[] {
    const total = weights.reduce((sum, weight) => sum + weight, 0);
    if (total === 0) return equally(amount, weights.length);
    const parts = weights.map((weight) => {
        const share = Math.floor((amount * weight) / total) || 0;
        return { share, remainder: amount * weight - share * total };
    });
    let left = amount - parts.reduce((sum, part) => sum + part.share, 0);
    for (const part of [...parts].sort((a, b) => b.remainder - a.remainder)) {
        if (left <= 0) break;
        part.share += 1;
        left -= 1;
    }
    return parts.map((part) => asCents(part.share));
}
