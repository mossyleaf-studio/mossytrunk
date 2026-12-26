<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import OrderRows from './OrderRows.vue';
import { dayKey, placeOf } from '../../composables/orderWording.ts';
import type { ListChange } from '../../../application/useListChange.ts';
import { toggleIds, useCheckedRange } from '../../composables/useCheckedRange.ts';
import type { OrderSummary } from '../../../domain/order.ts';

const props = withDefaults(defineProps<{
    orders: OrderSummary[];
    highlightId?: string | null | undefined;
    filtered?: boolean;
    error?: Error | null | undefined;
    change?: ListChange | null | undefined;
}>(), { highlightId: null, filtered: false, error: null, change: null });
const emit = defineEmits<{ retry: []; reset: [] }>();
const checkedIds = defineModel<string[]>('checkedIds', { required: true });

const { t } = useI18n();

const draining = ref(false);
const table = useTemplateRef<{ $el: HTMLElement }>('table');
const tableElement = () => table.value?.$el ?? null;

watch(() => props.orders, (next, previous) => {
    draining.value = Boolean(props.change?.removed) && next.length === 0 && previous.length > 0;
});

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

const checkedSet = computed(() => new Set(checkedIds.value));
const allChecked = computed(() => props.orders.length > 0 && props.orders.every((order) => checkedSet.value.has(order.id)));

const idsByDay = computed(() => Map.groupBy(props.orders, dayKey));
const dayIds = (order: OrderSummary) => (idsByDay.value.get(dayKey(order)) ?? []).map((dayOrder) => dayOrder.id);
const dayChecked = (order: OrderSummary) => dayIds(order).every((id) => checkedSet.value.has(id));

const checkDay = (order: OrderSummary, checked: boolean) => { checkedIds.value = toggleIds(checkedIds.value, dayIds(order), checked); };
const checkAll = (checked: boolean) => { checkedIds.value = toggleIds(checkedIds.value, props.orders.map((order) => order.id), checked); };

const { noteShift, setChecked } = useCheckedRange(checkedIds, () => grouped.value.map((order) => order.id));
</script>

<template>
    <EmptyState v-if="orders.length === 0 && !error && !draining">
        <template v-if="filtered">
            {{ t('orders.list.noMatch') }}
            <BaseButton variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
        </template>
        <template v-else>{{ t('orders.list.empty') }}</template>
    </EmptyState>
    <DataTable ref="table" remember-page fixed v-else :items="grouped" :error="error" class="order-list" @retry="emit('retry')">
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
            <OrderRows
                :rows="rows"
                :days="days"
                :checked="checkedSet"
                :day-checked="dayChecked"
                :highlight-id="highlightId"
                :change="change"
                :root="tableElement"
                @shift="noteShift"
                @check="setChecked"
                @check-day="checkDay"
                @settled="draining = false"
            />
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

.order-list :deep(.data-table__table) { border-collapse: separate; border-spacing: 0; }
.order-list :deep(thead th) { box-shadow: none; }
.order-list :deep(.data-table__scroll:has([data-sliding])) { overflow-y: clip; }

@media (prefers-reduced-motion: no-preference) {
    .order-list :deep(tr[data-sliding]) { transition: translate var(--duration-240) var(--ease-in-out), background var(--transition); }
}
</style>
