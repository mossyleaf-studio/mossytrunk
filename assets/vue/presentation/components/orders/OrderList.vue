<script setup lang="ts">
import { computed } from 'vue';
import { Ban, CircleHelp, Undo2, Unlink } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import PaymentMethod from './PaymentMethod.vue';
import { toggleIds, useCheckedRange } from '../../composables/useCheckedRange.ts';
import { formatDay, formatTime } from '../../../i18n/useDate.ts';
import type { OrderSummary } from '../../../domain/order.ts';

const props = withDefaults(defineProps<{
    orders: OrderSummary[];
    highlightId?: string | null | undefined;
    filtered?: boolean;
    error?: Error | null | undefined;
}>(), { highlightId: null, filtered: false, error: null });
const emit = defineEmits<{ retry: []; reset: [] }>();
const checkedIds = defineModel<string[]>('checkedIds', { required: true });

const { t } = useI18n();

const placeOf = (order: OrderSummary) => order.eventName ?? (order.source === 'manual' ? (order.channelName ?? t('orders.outsideEvents')) : t('orders.shop', { source: order.sourceLabel }));
const dayKey = (order: OrderSummary) => `${order.placedAt.slice(0, 10)}|${order.eventId ?? order.channelId ?? order.source}`;

const grouped = computed(() => [...props.orders].sort((a, b) => b.placedAt.slice(0, 10).localeCompare(a.placedAt.slice(0, 10))
    || Number(a.eventId === null) - Number(b.eventId === null)
    || placeOf(a).localeCompare(placeOf(b))
    || b.placedAt.localeCompare(a.placedAt)));

const days = computed(() => {
    const totals = new Map<string, { count: number; total: number; profit: number }>();
    for (const order of props.orders) {
        const key = dayKey(order);
        const day = totals.get(key) ?? { count: 0, total: 0, profit: 0 };
        totals.set(key, { count: day.count + 1, total: day.total + (order.refundedAt ? 0 : order.total), profit: day.profit + (order.refundedAt ? 0 : order.profit) });
    }
    return totals;
});

const sourceText = (order: OrderSummary) => (order.source === 'manual' ? '' : [order.sourceLabel, order.externalReferences.join(', ')].filter(Boolean).join(' · '));

const checkedSet = computed(() => new Set(checkedIds.value));
const allChecked = computed(() => props.orders.length > 0 && props.orders.every((order) => checkedSet.value.has(order.id)));

const idsByDay = computed(() => Map.groupBy(props.orders, dayKey));
const dayIds = (order: OrderSummary) => (idsByDay.value.get(dayKey(order)) ?? []).map((dayOrder) => dayOrder.id);
const dayChecked = (order: OrderSummary) => dayIds(order).every((id) => checkedSet.value.has(id));

const checkDay = (order: OrderSummary, checked: boolean) => { checkedIds.value = toggleIds(checkedIds.value, dayIds(order), checked); };
const checkAll = (checked: boolean) => { checkedIds.value = toggleIds(checkedIds.value, props.orders.map((order) => order.id), checked); };

const { noteShift, setChecked } = useCheckedRange(checkedIds, () => grouped.value.map((order) => order.id));

const withDayHeaders = (rows: OrderSummary[]) => rows.map((order, index) => {
    const previous = rows[index - 1];
    return { order, day: !previous || dayKey(previous) !== dayKey(order) ? days.value.get(dayKey(order)) : null };
});
</script>

<template>
    <EmptyState v-if="orders.length === 0 && !error">
        <template v-if="filtered">
            {{ t('orders.list.noMatch') }}
            <BaseButton variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
        </template>
        <template v-else>{{ t('orders.list.empty') }}</template>
    </EmptyState>
    <DataTable remember-page fixed v-else :items="grouped" :error="error" class="order-list" @retry="emit('retry')">
        <template #head>
            <tr>
                <th class="order-list__col-check">
                    <BaseCheckbox :model-value="allChecked" :aria-label="t('orders.list.selectAll')" @update:model-value="checkAll" />
                </th>
                <th class="order-list__col-reference">{{ t('orders.list.reference') }}</th>
                <th class="order-list__col-time">{{ t('orders.list.time') }}</th>
                <th class="order-list__col-payment">{{ t('orders.list.payment') }}</th>
                <th class="data-table__cell--number order-list__col-items">{{ t('orders.list.items') }}</th>
                <th class="data-table__cell--number order-list__col-discounts">{{ t('orders.list.discounts') }}</th>
                <th class="data-table__cell--number order-list__col-figure">{{ t('orders.list.total') }}</th>
                <th class="data-table__cell--number order-list__col-figure" :title="t('orders.list.profitHint')">{{ t('orders.list.profit') }}</th>
                <th class="order-list__col-source">{{ t('orders.list.source') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <template v-for="{ order, day } in withDayHeaders(rows)" :key="order.id">
                <tr v-if="day" class="data-table__band">
                    <td>
                        <BaseCheckbox
                            :model-value="dayChecked(order)"
                            :aria-label="t('orders.list.selectDay', { day: formatDay(order.placedAt), place: placeOf(order) })"
                            @update:model-value="checkDay(order, $event)"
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
                <tr :class="['order-list__row', { 'order-list__row--new': order.id === highlightId }]">
                    <td>
                        <BaseCheckbox
                            :model-value="checkedSet.has(order.id)"
                            :aria-label="t('orders.list.select', { reference: order.reference })"
                            @pointerdown="noteShift"
                            @keydown="noteShift"
                            @update:model-value="setChecked(order.id, $event)"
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
    </DataTable>
</template>

<style scoped>
.order-list :deep(.data-table__table) { min-width: 55rem; }
.order-list__col-check { width: 2.5rem; }
.order-list__col-reference { width: 13.5rem; }
.order-list__col-time { width: 4.5rem; }
.order-list__col-payment { width: 6rem; }
.order-list__col-items { width: 5rem; }
.order-list__col-discounts { width: 6rem; }
.order-list__col-figure { width: 7.25rem; }
.order-list__col-source { width: 10.75rem; }

@media (max-width: 87.5rem) {
    .order-list.data-table :deep(:is(th, td)) { padding-inline: var(--space-2); }
    .order-list__col-reference { width: 12rem; }
    .order-list__col-time { width: 3.5rem; }
    .order-list__col-payment,
    .order-list__col-discounts { width: 5rem; }
    .order-list__col-items { width: 4rem; }
    .order-list__col-figure { width: 6.25rem; }
}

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

@keyframes order-list-highlight {
    from { background: var(--color-accent-soft); }
    to { background: transparent; }
}
</style>
