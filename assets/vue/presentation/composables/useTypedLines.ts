import { computed, ref, watch, type Ref } from 'vue';
import type { DraftLine } from '../../domain/commission.ts';
import { toCents } from '../../domain/cents.ts';
import { typedNumber, type PricedLine } from '../../domain/commissionTotals.ts';
import { intlLocale } from '../../i18n/locale.js';

export function useTypedLines(lines: Ref<DraftLine[]>) {
    const typed = ref<{ line: DraftLine; value: Partial<PricedLine> }>();
    const stopTyping = () => { typed.value = undefined; };
    watch(lines, stopTyping, { deep: true });
    const shown = computed(() => lines.value.map((line) => (typed.value?.line === line ? { ...line, ...typed.value.value } : line)));
    const read = (event: Event) => typedNumber((event.target as HTMLInputElement).value, intlLocale() ?? undefined);
    const typeQuantity = (line: DraftLine, event: Event) => { typed.value = { line, value: { quantity: read(event) } }; };
    const typePrice = (line: DraftLine, event: Event) => { typed.value = { line, value: { unitPrice: toCents(read(event)) } }; };

    return { shown, typeQuantity, typePrice, stopTyping };
}
