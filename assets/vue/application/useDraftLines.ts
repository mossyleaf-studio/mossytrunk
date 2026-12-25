import { reactive } from 'vue';
import { addLine, removeLine, requestedOf, setLineQuantity, type AddedLine, type DraftLine } from '../domain/orderDraft.ts';

export function useDraftLines() {
    const lines = reactive<DraftLine[]>([]);

    return {
        lines,
        add: (line: AddedLine) => addLine(lines, line),
        setQuantity: (key: string, quantity: number) => setLineQuantity(lines, key, quantity),
        remove: (key: string) => removeLine(lines, key),
        requested: () => requestedOf(lines),
    };
}
