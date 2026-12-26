<script setup lang="ts">
import { computed } from 'vue';
import { Ban, CircleHelp, Undo2, Unlink } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import PaymentMethod from './PaymentMethod.vue';
import { dayKey, placeOf } from '../../composables/orderWording.ts';
import { useOrderRowMotion, type DayFigures, type OrderEntry } from '../../composables/useOrderRowMotion.ts';
import { formatDay, formatTime } from '../../../i18n/useDate.ts';
import type { ListChange } from '../../../application/useListChange.ts';
import type { OrderSummary } from '../../../domain/order.ts';

const props = defineProps<{
    rows: OrderSummary[];
    days: Map<string, DayFigures>;
    checked: Set<string>;
    dayChecked: (order: OrderSummary) => boolean;
    highlightId?: string | null | undefined;
    change: ListChange | null;
    root: () => HTMLElement | null;
}>();
const emit = defineEmits<{ shift: [event: MouseEvent | KeyboardEvent]; check: [id: string, checked: boolean]; checkDay: [order: OrderSummary, checked: boolean]; settled: [] }>();

const { t } = useI18n();

const sourceText = (order: OrderSummary) => (order.source === 'manual' ? '' : [order.sourceLabel, order.externalReferences.join(', ')].filter(Boolean).join(' · '));

const entries = computed(() => props.rows.flatMap((order, index): OrderEntry[] => {
    const previous = props.rows[index - 1];
    const row = { key: order.id, order };
    const opensDay = !previous || dayKey(previous) !== dayKey(order);
    return opensDay ? [{ key: dayKey(order), order, day: props.days.get(dayKey(order)) }, row] : [row];
}));
const shown = useOrderRowMotion({ entries: () => entries.value, change: () => props.change, root: () => props.root(), settled: () => emit('settled') });
</script>

<template>
    <template v-for="{ key, order, day, entering, leaving } in shown" :key="key">
        <tr v-if="day" :class="['data-table__band', { 'order-list__entering': entering, 'order-list__row-leave-active': leaving }]" :inert="leaving">
            <td>
                <BaseCheckbox
                    :model-value="leaving || dayChecked(order)"
                    :aria-label="t('orders.list.selectDay', { day: formatDay(order.placedAt), place: placeOf(order) })"
                    @update:model-value="emit('checkDay', order, $event)"
                />
            </td>
            <th scope="rowgroup" colspan="5">
                {{ formatDay(order.placedAt) }}
                <span class="order-list__place">
                    · <a v-if="order.eventId" :href="`/events/${order.eventId}`">{{ order.eventName }}</a><template v-else>{{ placeOf(order) }}</template>
                    · {{ t('orders.list.dayCount', day.count) }}
                </span>
            </th>
            <td class="data-table__cell--number"><MoneyAmount :cents="day.total" /></td>
            <td class="data-table__cell--number"><MoneyAmount :cents="day.profit" signed /></td>
            <td></td>
        </tr>
        <tr v-else :class="['order-list__row', { 'order-list__row--new': order.id === highlightId, 'order-list__entering': entering, 'order-list__row-leave-active': leaving }]" :inert="leaving">
            <td>
                <BaseCheckbox
                    :model-value="leaving || checked.has(order.id)"
                    :aria-label="t('orders.list.select', { reference: order.reference })"
                    @pointerdown="emit('shift', $event)"
                    @keydown="emit('shift', $event)"
                    @update:model-value="emit('check', order.id, $event)"
                />
            </td>
            <td class="order-list__reference data-table__cell--truncate">
                <a :href="`/orders/${order.id}`" :title="order.reference">{{ order.reference }}</a>
            </td>
            <td class="order-list__time">{{ formatTime(order.placedAt) }}</td>
            <td class="order-list__payment"><PaymentMethod :method="order.paymentMethod" /></td>
            <td class="data-table__cell--number">{{ order.itemCount }}</td>
            <td class="data-table__cell--number order-list__discount">
                <MoneyAmount v-if="order.discountTotal > 0" :cents="-order.discountTotal" />
                <template v-else-if="order.discountTotal < 0">+<MoneyAmount :cents="-order.discountTotal" /></template>
            </td>
            <td :class="['data-table__cell--number', 'order-list__total', { 'order-list__total--refunded': order.refundedAt }]"><MoneyAmount :cents="order.total" /></td>
            <td class="data-table__cell--number"><MoneyAmount v-if="!order.refundedAt" :cents="order.profit" signed /></td>
            <td>
                <div class="order-list__source">
                    <span v-if="sourceText(order)" class="order-list__source-text" :title="sourceText(order)">{{ sourceText(order) }}</span>
                    <StatusBadge v-if="order.refundedAt" tone="danger" :icon="order.cancelled ? Ban : Undo2">{{ order.cancelled ? t('orders.list.cancelled') : t('orders.list.refunded') }}</StatusBadge>
                    <StatusBadge v-else-if="order.unidentifiedLines > 0" tone="warning" :icon="Unlink" :title="t('orders.list.unassigned', order.unidentifiedLines)">{{ t('orders.list.toLink', order.unidentifiedLines) }}</StatusBadge>
                    <StatusBadge v-else-if="order.unknownCosts > 0" tone="warning" :icon="CircleHelp" :title="t('orders.list.unknownCost', order.unknownCosts)">{{ t('orders.list.unknownCostBadge') }}</StatusBadge>
                </div>
                <span v-if="order.note" class="order-list__note" :title="order.note">{{ order.note }}</span>
            </td>
        </tr>
    </template>
</template>

<style scoped>
.order-list__place { color: var(--color-muted); font-weight: 400; }
.order-list__time { font-variant-numeric: tabular-nums; }
.order-list__payment { color: var(--color-muted); font-size: var(--font-size-md); }
.order-list__discount { color: var(--color-muted); }
.order-list__total { font-weight: 600; }
.order-list__total--refunded { color: var(--color-subtle); text-decoration: line-through; }

.order-list__reference { font-size: var(--font-size-sm); font-variant-numeric: tabular-nums; }
.order-list__reference a { text-decoration: none; }
.order-list__reference a:hover { text-decoration: underline; }
.order-list__note { display: block; overflow: hidden; color: var(--color-muted); font-size: var(--font-size-sm); font-style: italic; text-overflow: ellipsis; white-space: nowrap; }

.order-list__source { display: flex; align-items: center; gap: var(--space-2); min-width: 0; }
.order-list__source-text { min-width: 0; overflow: hidden; color: var(--color-muted); font-size: var(--font-size-sm); text-overflow: ellipsis; white-space: nowrap; }
.order-list__source :deep(.status-badge) { flex-shrink: 0; }

.order-list__row--new { animation: order-list-highlight 2.4s ease-out; }

@media (prefers-reduced-motion: no-preference) {
    .order-list__entering { animation: fade-in var(--duration-240) var(--ease-out); }
    .order-list__row--new.order-list__entering { animation: order-list-highlight 2.4s ease-out, fade-in var(--duration-240) var(--ease-out); }
    .order-list__row-leave-active { animation: order-list-leave var(--duration-120) var(--ease-out) forwards; }
}

@keyframes order-list-leave { to { opacity: 0; } }

@keyframes order-list-highlight {
    from { background: var(--color-accent-soft); }
    to { background: transparent; }
}
</style>
