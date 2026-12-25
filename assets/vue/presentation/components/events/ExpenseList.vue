<script setup lang="ts">
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { Pencil, Trash2 } from '@lucide/vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { unbroken } from '../../composables/unbroken.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { EventExpense } from '../../../domain/event.ts';

defineProps<{
    expenses: EventExpense[];
    total: Cents;
}>();
const emit = defineEmits<{ edit: [expense: EventExpense]; remove: [expense: EventExpense] }>();
const { t } = useI18n();
</script>

<template>
    <EmptyState v-if="expenses.length === 0">{{ t('events.expenses.empty') }}</EmptyState>
    <DataTable v-else fit :items="expenses" class="expense-list">
        <template #head>
            <tr>
                <th>{{ t('events.expenses.label') }}</th>
                <th class="data-table__cell--number">{{ t('events.expenses.amount') }}</th>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('events.expenses.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="expense in rows" :key="expense.id">
                <td :class="{ 'data-table__cell--wrap': unbroken(expense.label) || unbroken(expense.originName) }">
                    {{ expense.label }}
                    <span v-if="expense.sharedBy > 1 || !expense.own" class="expense-list__share">
                        <template v-if="!expense.own">{{ t('events.expenses.sharedFrom') }} <a :href="`/events/${expense.originId}`">{{ expense.originName }}</a> · </template>
                        {{ t('events.expenses.sharedBy', { count: expense.sharedBy }) }} · <MoneyAmount :cents="expense.fullAmount" /> {{ t('events.expenses.inAll') }}
                    </span>
                    <span v-else-if="expense.sharedOverEvents !== null || expense.sharedUntil !== null" class="expense-list__share">{{ t('events.expenses.sharedLater') }}</span>
                </td>
                <td class="data-table__cell--number"><MoneyAmount :cents="expense.amount" /></td>
                <td class="data-table__cell--actions">
                    <template v-if="expense.own">
                        <IconButton :icon="Pencil" :label="t('events.expenses.edit', { label: expense.label })" @click="emit('edit', expense)" />
                        <IconButton :icon="Trash2" :label="t('events.expenses.remove', { label: expense.label })" variant="danger" @click="emit('remove', expense)" />
                    </template>
                </td>
            </tr>
        </template>
        <template #foot>
            <tr>
                <td>{{ t('events.expenses.total') }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="total" /></td>
                <td />
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.expense-list { container-type: inline-size; }
.expense-list :deep(th),
.expense-list :deep(td) { padding-inline: var(--space-2); }

@container (max-width: 20rem) {
    .expense-list :deep(table),
    .expense-list :deep(tbody),
    .expense-list :deep(tfoot) { display: block; }
    .expense-list :deep(thead) { position: absolute; width: 0.0625rem; height: 0.0625rem; overflow: hidden; clip-path: inset(50%); }
    .expense-list tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; column-gap: var(--space-3); padding: var(--space-2) 0; border-bottom: 0.0625rem solid var(--color-border); }
    .expense-list td { height: auto; padding: 0; border: none; }
    .expense-list td:first-child { grid-column: 1 / -1; }
    .expense-list td.data-table__cell--number { text-align: left; }
}
.expense-list__share { display: block; color: var(--color-muted); font-size: var(--font-size-xs); }
</style>
