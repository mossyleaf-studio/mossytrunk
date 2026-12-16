export const roundHalfAwayFromZero = (value) => Math.sign(value) * Math.round(Math.abs(value)) + 0;

export const toCents = (euros) => roundHalfAwayFromZero(Number((euros * 100).toPrecision(12)));
export const toBasisPoints = (percent) => toCents(percent);
export const fromCents = (cents) => cents / 100;

export const prorate = (cents, part, whole) => roundHalfAwayFromZero((cents * part) / whole);

export const RATE_PAR = 1_000_000;
export const inEuros = (cents, rate) => prorate(cents, roundHalfAwayFromZero(rate * RATE_PAR), RATE_PAR);

export function equally(amount, parts) {
    const base = Math.floor(amount / parts);
    const left = amount - base * parts;
    return Array.from({ length: parts }, (_, index) => base + (index < left ? 1 : 0));
}

export function proportionally(amount, weights) {
    const total = weights.reduce((sum, weight) => sum + weight, 0);
    if (total === 0) return equally(amount, weights.length);
    const shares = weights.map((weight) => Math.floor((amount * weight) / total) || 0);
    const order = weights.map((weight, index) => ({ index, remainder: amount * weight - shares[index] * total })).sort((a, b) => b.remainder - a.remainder);
    let left = amount - shares.reduce((sum, share) => sum + share, 0);
    for (const { index } of order) {
        if (left <= 0) break;
        shares[index] += 1;
        left -= 1;
    }
    return shares;
}
