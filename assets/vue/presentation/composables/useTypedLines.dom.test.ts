import { describe, expect, it } from 'vitest';
import { nextTick, ref } from 'vue';
import { toCents } from '../../domain/cents.ts';
import type { DraftLine } from '../../domain/commission.ts';
import { commissionTotal } from '../../domain/commissionTotals.ts';
import { useTypedLines } from './useTypedLines.ts';
import { present } from '../../domain/present.ts';

const typing = (value: string) => {
    const input = document.createElement('input');
    const event = new Event('input');
    input.value = value;
    input.dispatchEvent(event);
    return event;
};

describe('useTypedLines', () => {
    it('follows what is typed until the field is left or the lines change', async () => {
        const lines = ref<DraftLine[]>([{ name: 'Portrait', details: '', quantity: 2, unitPrice: toCents(10) }]);
        const { shown, typeQuantity, typePrice, stopTyping } = useTypedLines(lines);
        const first = () => present(lines.value[0]);

        typeQuantity(first(), typing('3'));
        expect(commissionTotal(shown.value)).toBe(3000);
        typePrice(first(), typing(''));
        expect(commissionTotal(shown.value)).toBe(0);

        stopTyping();
        expect(commissionTotal(shown.value)).toBe(2000);

        typeQuantity(first(), typing('5'));
        first().quantity = 4;
        await nextTick();
        expect(commissionTotal(shown.value)).toBe(4000);
    });
});
