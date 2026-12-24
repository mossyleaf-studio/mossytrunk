<script setup>
import { Pencil, Trash2 } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import IconButton from '../ui/IconButton.vue';
import { formatCostAmount } from '../../../composables/useChannelCosts.ts';

defineProps({
    costs: { type: Array, required: true },
});
const emit = defineEmits(['edit', 'remove', 'add']);
const { t } = useI18n();
</script>

<template>
    <EmptyState v-if="costs.length === 0" :action="t('channels.costs.add')" @action="emit('add')">{{ t('channels.costs.empty') }}</EmptyState>
    <DataTable v-else fit :items="costs">
        <template #head>
            <tr>
                <th>{{ t('channels.costs.label') }}</th>
                <th class="data-table__cell--number">{{ t('channels.costs.amount') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('channels.costs.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="cost in rows" :key="cost.id">
                <td>{{ cost.label }}</td>
                <td class="data-table__cell--number">{{ formatCostAmount(cost) }}</td>
                <td class="data-table__cell--actions">
                    <IconButton :icon="Pencil" :label="t('channels.costs.edit', { label: cost.label })" @click="emit('edit', cost)" />
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('channels.costs.remove', { label: cost.label })"
                        :confirm-label="t('channels.costs.removeConfirm')"
                        :message="t('channels.costs.removeMessage')"
                        @confirm="emit('remove', cost)"
                    />
                </td>
            </tr>
        </template>
    </DataTable>
</template>
