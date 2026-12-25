<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { formatDate } from '../../../i18n/useDate.ts';
import { SUPPLIER_ORDER_STATUSES } from '../../composables/supplierOrderWording.ts';
import { unbroken } from '../../composables/unbroken.ts';
import type { SupplierOrder } from '../../../domain/supplierOrder.ts';

const { t } = useI18n();

withDefaults(defineProps<{
    orders: SupplierOrder[];
    filtered?: boolean | undefined;
    error?: Error | null | undefined;
}>(), { filtered: false, error: null });
const emit = defineEmits<{ retry: []; reset: [] }>();
</script>

<template>
    <EmptyState v-if="orders.length === 0 && !error">
        <template v-if="filtered">
            {{ t('purchasing.list.noMatch') }}
            <BaseButton variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
        </template>
        <template v-else>{{ t('purchasing.list.empty') }}</template>
    </EmptyState>
    <DataTable remember-page v-else :items="orders" :error="error" class="supplier-order-list" @retry="emit('retry')">
        <template #head>
            <tr>
                <th>{{ t('purchasing.list.order') }}</th>
                <th>{{ t('purchasing.list.supplier') }}</th>
                <th>{{ t('purchasing.list.orderedOn') }}</th>
                <th class="data-table__cell--number">{{ t('purchasing.list.lines') }}</th>
                <th class="data-table__cell--number">{{ t('purchasing.list.items') }}</th>
                <th class="data-table__cell--number">{{ t('purchasing.list.total') }}</th>
                <th>{{ t('purchasing.list.status') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="order in rows" :key="order.id">
                <td :class="{ 'data-table__cell--wrap': unbroken(order.supplierReference) }">
                    <a class="supplier-order-list__reference" :href="`/supplier-orders/${order.id}`">{{ order.reference }}</a>
                    <span v-if="order.supplierReference" class="supplier-order-list__supplier-reference">{{ t('purchasing.list.supplierReference', { reference: order.supplierReference }) }}</span>
                </td>
                <td :class="{ 'data-table__cell--wrap': unbroken(order.supplier.name) }">{{ order.supplier.name }}</td>
                <td>{{ formatDate(order.orderedOn) }}</td>
                <td class="data-table__cell--number">{{ order.lines.length }}</td>
                <td class="data-table__cell--number">
                    {{ order.receivedUnits ?? order.orderedUnits }}
                    <span v-if="order.receivedUnits !== null && order.receivedUnits !== order.orderedUnits" class="supplier-order-list__planned">{{ t('purchasing.list.ofOrdered', { count: order.orderedUnits }) }}</span>
                </td>
                <td class="data-table__cell--number"><MoneyAmount :cents="order.total" :currency="order.currency" /></td>
                <td>
                    <StatusBadge :tone="SUPPLIER_ORDER_STATUSES[order.status].tone">{{ t(SUPPLIER_ORDER_STATUSES[order.status].label) }}</StatusBadge>
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.supplier-order-list__reference { white-space: nowrap; }
.supplier-order-list__supplier-reference { display: block; color: var(--color-muted); font-size: var(--font-size-xs); }
.supplier-order-list__planned { display: block; color: var(--color-muted); font-size: var(--font-size-xs); }
</style>
