import { computed, ref } from 'vue';
import type { OrderPreview } from '../domain/order.ts';
import type { OrderPayload } from '../domain/orderPayload.ts';
import { previewOrder } from '../infrastructure/api/orders.ts';
import { hasFieldErrors } from '../infrastructure/payloadGuards.ts';
import { useDebouncedQuery } from './useDebouncedQuery.ts';
import { useDraftLines } from './useDraftLines.ts';
import { describeError } from './describeError.ts';
import { nowForInput } from '../domain/days.ts';

export function useOrderDraft(defaultChannelId: () => string = () => '') {
    const placedAt = ref(nowForInput());
    const items = useDraftLines();
    const discountRuleIds = ref<string[]>([]);
    const chosenChannelId = ref('');
    const channelId = computed({
        get: () => chosenChannelId.value || defaultChannelId(),
        set: (value: string) => { chosenChannelId.value = value; },
    });
    const eventId = ref('');
    const note = ref('');

    function reset() {
        items.lines.splice(0, items.lines.length);
        discountRuleIds.value = [];
        note.value = '';
        preview.value = null;
        error.value = null;
    }

    const payload = (): OrderPayload => ({
        placedAt: placedAt.value,
        lines: items.requested(),
        discountRuleIds: discountRuleIds.value,
        channelId: channelId.value || null,
        eventId: eventId.value || null,
        note: note.value,
    });

    const { result: preview, error } = useDebouncedQuery<OrderPreview>(
        [placedAt, items.lines, discountRuleIds, channelId],
        () => (items.lines.length === 0 || !placedAt.value ? null : previewOrder(payload())),
        { delay: 200, deep: true },
    );
    const previewError = computed(() => (error.value ? (hasFieldErrors(error.value) ? error.value.fieldErrors['lines'] : undefined) ?? describeError(error.value).message : null));

    return { placedAt, items, discountRuleIds, channelId, eventId, note, preview, previewError, reset, payload };
}
