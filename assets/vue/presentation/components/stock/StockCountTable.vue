<script setup>
import { useI18n } from 'vue-i18n';
import BaseNumberField from '../ui/BaseNumberField.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import FieldError from '../ui/FieldError.vue';
import QuantityGap from '../ui/QuantityGap.vue';
import StatusBadge from '../ui/StatusBadge.vue';

const props = defineProps({
    lines: { type: Array, required: true },
    counts: { type: Object, required: true },
    keyOf: { type: Function, required: true },
    errors: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update-count']);
const { t } = useI18n();

const difference = (line, count) => (count === null || count === undefined ? null : count - line.onHand);
const countOf = (line) => props.counts[props.keyOf(line)];
const updateCount = (line, value) => emit('update-count', props.keyOf(line), value);
</script>

<template>
    <EmptyState v-if="lines.length === 0">{{ t('stock.count.empty') }}</EmptyState>
    <DataTable v-else :items="lines" :page-size="50" class="stock-count-table">
        <template #head>
            <tr>
                <th>{{ t('stock.count.item') }}</th>
                <th class="data-table__cell--number">{{ t('stock.count.soldAtEvent') }}</th>
                <th class="data-table__cell--number">{{ t('stock.count.expected') }}</th>
                <th class="stock-count-table__count">{{ t('stock.count.counted') }}</th>
                <th class="data-table__cell--number">{{ t('stock.count.difference') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="line in rows" :key="keyOf(line)">
                <td class="data-table__cell--wrap stock-count-table__item">{{ line.label }}</td>
                <td class="data-table__cell--number">{{ line.soldAtEvent || '' }}</td>
                <td class="data-table__cell--number">{{ line.onHand }}</td>
                <td class="stock-count-table__count">
                    <BaseNumberField :model-value="countOf(line)" :min="0" class="stock-count-table__input" :label="t('stock.count.countedOf', { label: line.label })" @update:model-value="updateCount(line, $event)" />
                    <FieldError v-if="errors[keyOf(line)]">{{ errors[keyOf(line)] }}</FieldError>
                </td>
                <td class="data-table__cell--number">
                    <StatusBadge v-if="difference(line, counts[keyOf(line)]) === 0" tone="success">{{ t('stock.count.ok') }}</StatusBadge>
                    <QuantityGap v-else :gap="difference(line, counts[keyOf(line)])" />
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.stock-count-table__item { min-width: 11rem; }
.stock-count-table__count { width: 10rem; }
.stock-count-table__input { max-width: 10rem; }
</style>
