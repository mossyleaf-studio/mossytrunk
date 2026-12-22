import { describe, expect, it } from 'vitest';
import { commissionTotal, lineTotal, typedNumber } from './commissionTotals.ts';

describe('commission totals', () => {
    it('adds up quantity times unit price', () => {
        expect(commissionTotal([{ quantity: 2, unitPrice: 1500 }, { quantity: 3, unitPrice: 0 }, { quantity: 1, unitPrice: 250 }])).toBe(3250);
    });

    it('counts a line still being filled as nothing', () => {
        expect(lineTotal({ quantity: undefined, unitPrice: 500 })).toBe(0);
        expect(lineTotal({ quantity: 2, unitPrice: null })).toBe(0);
        expect(commissionTotal([])).toBe(0);
    });

    it('reads what is being typed in the language of the page', () => {
        expect(typedNumber('1 234,5 €', 'fr-FR')).toBe(1234.5);
        expect(typedNumber('€1,234.50', 'en-GB')).toBe(1234.5);
        expect(typedNumber('12,', 'fr-FR')).toBe(12);
        expect(typedNumber('', 'fr-FR')).toBe(0);
    });
});
