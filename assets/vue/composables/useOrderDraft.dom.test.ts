import { describe, expect, it, vi } from 'vitest';
import { useDraftLines } from './useOrderDraft.ts';

vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

describe('useDraftLines', () => {
    it('keeps the quantity of a line added twice within the accepted maximum', () => {
        const { lines, add } = useDraftLines();

        add({ productId: 'print', quantity: 999_999 });
        add({ productId: 'print', quantity: 5 });

        expect(lines.map((line) => line.quantity)).toEqual([1_000_000]);
    });
});
