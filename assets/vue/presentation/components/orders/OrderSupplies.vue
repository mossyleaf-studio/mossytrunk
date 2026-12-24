<script setup>
import { Trash2 } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';

defineProps({
    supplies: { type: Array, required: true },
    removable: { type: Boolean, default: true },
});
const emit = defineEmits(['remove']);
const { t } = useI18n();
</script>

<template>
    <EmptyState v-if="supplies.length === 0">{{ t('orders.supplies.empty') }}</EmptyState>
    <DataTable v-else fit :items="supplies">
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
                <td>{{ supply.label }}</td>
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
