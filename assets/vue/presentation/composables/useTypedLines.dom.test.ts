import { describe, expect, it } from 'vitest';
import { nextTick, ref } from 'vue';
import type { DraftLine } from '../../domain/commission.ts';
import { commissionTotal } from '../../domain/commissionTotals.ts';
import { useTypedLines } from './useTypedLines.ts';

const typing = (value: string) => ({ target: { value } }) as unknown as Event;

describe('useTypedLines', () => {
    it('follows what is typed until the field is left or the lines change', async () => {
        const lines = ref<DraftLine[]>([{ name: 'Portrait', details: '', quantity: 2, unitPrice: 1000 }]);
        const { shown, typeQuantity, typePrice, stopTyping } = useTypedLines(lines);

        typeQuantity(lines.value[0], typing('3'));
        expect(commissionTotal(shown.value)).toBe(3000);
        typePrice(lines.value[0], typing(''));
        expect(commissionTotal(shown.value)).toBe(0);

        stopTyping();
        expect(commissionTotal(shown.value)).toBe(2000);

        typeQuantity(lines.value[0], typing('5'));
        lines.value[0].quantity = 4;
        await nextTick();
        expect(commissionTotal(shown.value)).toBe(4000);
    });
});
