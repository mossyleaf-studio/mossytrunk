<script setup lang="ts">
import { Pencil, Trash2 } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import IconButton from '../ui/IconButton.vue';
import { formatCostAmount } from '../../composables/useChannelCosts.ts';
import { unbroken } from '../../composables/unbroken.ts';
import type { ChannelCost } from '../../../domain/channel.ts';

defineProps<{ costs: ChannelCost[] }>();
const emit = defineEmits<{ edit: [cost: ChannelCost]; remove: [cost: ChannelCost]; add: [] }>();
const { t } = useI18n();
</script>

<template>
    <EmptyState v-if="costs.length === 0" :action="t('channels.costs.add')" @action="emit('add')">{{ t('channels.costs.empty') }}</EmptyState>
    <DataTable v-else fit class="channel-costs" :items="costs">
        <template #head>
            <tr>
                <th>{{ t('channels.costs.label') }}</th>
                <th class="data-table__cell--number">{{ t('channels.costs.amount') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('channels.costs.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="cost in rows" :key="cost.id">
                <td :class="{ 'data-table__cell--wrap': unbroken(cost.label) }">{{ cost.label }}</td>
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

<style scoped>
@media (width < 40rem) {
    .channel-costs.data-table :deep(:is(table, thead, tbody)) { display: block; }
    .channel-costs.data-table :deep(tr) { display: grid; grid-template-columns: 1fr 6rem; }
    .channel-costs.data-table :deep(:is(th, td)) { height: auto; padding: var(--space-1) var(--space-2); }
    .channel-costs.data-table :deep(tr > :first-child) { grid-column: 1 / -1; border-bottom: none; }
    .channel-costs.data-table :deep(tbody .data-table__cell--number) { align-content: center; }
}
</style>
