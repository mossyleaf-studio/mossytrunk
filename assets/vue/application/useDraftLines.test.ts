import { describe, expect, it } from 'vitest';
import { useDraftLines } from './useDraftLines.ts';

describe('useDraftLines', () => {
    it('keeps the quantity of a line added twice within the accepted maximum', () => {
        const { lines, add } = useDraftLines();

        add({ productId: 'print', quantity: 999_999 });
        add({ productId: 'print', quantity: 5 });

        expect(lines.map((line) => line.quantity)).toEqual([1_000_000]);
    });
});
