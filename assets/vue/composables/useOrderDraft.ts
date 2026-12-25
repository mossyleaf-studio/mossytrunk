import { computed, reactive, ref } from 'vue';
import type { OrderPreview } from '../domain/order.ts';
import { useApi } from '../infrastructure/useApi.ts';
import type { ApiError } from '../infrastructure/http.ts';
import { useDebouncedQuery } from '../application/useDebouncedQuery.ts';
import { describeError } from '../application/describeError.ts';
import { nowForInput } from '../domain/days.ts';

export const MAX_QUANTITY = 1_000_000;

interface DraftLine {
    key: string;
    productId: string;
    variant: string | null;
    quantity: number;
}

type Requested = Pick<DraftLine, 'productId' | 'quantity'> & { variant?: string | null };

export function useDraftLines() {
    const lines = reactive<DraftLine[]>([]);

    const sameTuple = (a: Omit<Requested, 'quantity'>, b: Omit<Requested, 'quantity'>) => a.productId === b.productId && (a.variant ?? null) === (b.variant ?? null);

    function add({ productId, variant, quantity }: Requested) {
        const existing = lines.find((line) => sameTuple(line, { productId, variant }));
        if (existing) {
            existing.quantity = Math.min(MAX_QUANTITY, existing.quantity + quantity);
            return;
        }
        lines.push({ key: `${productId}|${variant ?? ''}`, productId, variant: variant ?? null, quantity });
    }

    function setQuantity(key: string, quantity: number) {
        const line = lines.find((l) => l.key === key);
        if (!line) return;
        if (quantity < 1) {
            remove(key);
            return;
        }
        line.quantity = quantity;
    }

    function remove(key: string) {
        const index = lines.findIndex((l) => l.key === key);
        if (index !== -1) lines.splice(index, 1);
    }

    const requested = () => lines.map(({ productId, variant, quantity }) => ({ productId, variant, quantity }));

    return { lines, add, setQuantity, remove, requested };
}

export function useOrderDraft(defaultChannelId: () => string = () => '') {
    const api = useApi();
    const placedAt = ref(nowForInput());
    const { lines, add, setQuantity, remove, requested } = useDraftLines();
    const discountRuleIds = ref<string[]>([]);
    const chosenChannelId = ref('');
    const channelId = computed({
        get: () => chosenChannelId.value || defaultChannelId(),
        set: (value: string) => { chosenChannelId.value = value; },
    });
    const eventId = ref('');
    const note = ref('');

    function reset() {
        lines.splice(0, lines.length);
        discountRuleIds.value = [];
        note.value = '';
        preview.value = null;
        error.value = null;
    }

    const payload = () => ({
        placedAt: placedAt.value,
        lines: requested(),
        discountRuleIds: discountRuleIds.value,
        channelId: channelId.value || null,
        eventId: eventId.value || null,
        note: note.value,
    });

    const { result: preview, error } = useDebouncedQuery<OrderPreview>(
        [placedAt, lines, discountRuleIds, channelId],
        () => (lines.length === 0 || !placedAt.value ? null : api.query<OrderPreview>('/api/orders/preview', payload())),
        { delay: 200, deep: true },
    );
    const previewError = computed(() => (error.value ? (error.value as ApiError).fieldErrors?.lines ?? describeError(error.value).message : null));

    return { placedAt, lines, discountRuleIds, channelId, eventId, note, preview, previewError, add, setQuantity, remove, reset, payload };
}
