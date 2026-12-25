<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { unbroken } from '../../composables/unbroken.ts';
import type { OrderSupply } from '../../../domain/order.ts';

withDefaults(defineProps<{ supplies: OrderSupply[]; removable?: boolean }>(), { removable: true });
const emit = defineEmits<{ remove: [supply: OrderSupply] }>();
const { t } = useI18n();
</script>

<template>
    <EmptyState v-if="supplies.length === 0">{{ t('orders.supplies.empty') }}</EmptyState>
    <DataTable v-else fit class="order-supplies" :items="supplies">
        <template #head>
            <tr>
                <th>{{ t('orders.supplies.supply') }}</th>
                <th class="data-table__cell--number">{{ t('orders.supplies.quantity') }}</th>
                <th class="data-table__cell--number">{{ t('orders.supplies.costColumn') }}</th>
                <th v-if="removable" class="data-table__cell--actions"><VisuallyHidden>{{ t('orders.supplies.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="supply in rows" :key="supply.id">
                <td :class="{ 'data-table__cell--wrap': unbroken(supply.label) }">{{ supply.label }}</td>
                <td class="data-table__cell--number">{{ supply.quantity }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="supply.cost" /></td>
                <td v-if="removable" class="data-table__cell--actions">
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('orders.supplies.remove', { label: supply.label })"
                        :confirm-label="t('orders.supplies.removeConfirm')"
                        :message="t('orders.supplies.removeMessage')"
                        @confirm="emit('remove', supply)"
                    />
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
@media (width < 40rem) {
    .order-supplies.data-table :deep(:is(table, thead, tbody)) { display: block; }
    .order-supplies.data-table :deep(tr) { display: grid; grid-template-columns: repeat(2, 1fr) 3rem; }
    .order-supplies.data-table :deep(:is(th, td)) { height: auto; padding: var(--space-1) var(--space-2); }
    .order-supplies.data-table :deep(tr > :first-child) { grid-column: 1 / -1; border-bottom: none; }
    .order-supplies.data-table :deep(tbody .data-table__cell--number) { align-content: center; }
}
</style>
