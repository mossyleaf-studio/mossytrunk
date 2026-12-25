import { describe, expect, it } from 'vitest';
import { addLine, requestedOf, setLineQuantity, type DraftLine } from './orderDraft.ts';

const drafted = (): DraftLine[] => {
    const lines: DraftLine[] = [];
    addLine(lines, { productId: 'print', quantity: 2 });
    return lines;
};

describe('draft lines', () => {
    it('makes one line of the same product and variant, a missing variant being null, capped at the maximum', () => {
        const lines = drafted();
        addLine(lines, { productId: 'print', variant: null, quantity: 3 });
        expect(requestedOf(lines)).toEqual([{ productId: 'print', variant: null, quantity: 5 }]);

        addLine(lines, { productId: 'print', quantity: 999_999 });
        expect(lines.map((line) => line.quantity)).toEqual([1_000_000]);
    });

    it('keeps another variant on a line of its own', () => {
        const lines = drafted();
        addLine(lines, { productId: 'print', variant: 'A4', quantity: 1 });

        expect(lines.map((line) => line.key)).toEqual(['print|', 'print|A4']);
    });

    it('changes a quantity, removes the line under 1 and ignores an unknown line', () => {
        const lines = drafted();
        setLineQuantity(lines, 'print|', 7);
        setLineQuantity(lines, 'unknown', 0);
        expect(lines.map((line) => line.quantity)).toEqual([7]);

        setLineQuantity(lines, 'print|', 0);
        expect(lines).toEqual([]);
    });
});
