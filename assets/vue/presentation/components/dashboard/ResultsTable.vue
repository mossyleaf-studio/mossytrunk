<script setup lang="ts" generic="Row extends PeriodResult">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import type { PeriodResult } from '../../../domain/dashboard.ts';

const props = withDefaults(defineProps<{
    rows: Row[];
    labelHeader: string;
    label: (row: Row) => string | number;
    total?: PeriodResult | null | undefined;
    collapsible?: boolean | undefined;
}>(), { total: null, collapsible: false });

const { t } = useI18n();

const isEmpty = (row: Row) => row.orderCount === 0 && row.expenses === 0 && row.commissions === 0;
const showAll = ref(false);
const emptyCount = computed(() => props.rows.filter(isEmpty).length);
const visibleRows = computed(() => (props.collapsible && !showAll.value ? props.rows.filter((row) => !isEmpty(row)) : props.rows));
</script>

<template>
    <div class="results-table">
        <DataTable :items="visibleRows">
            <template #head>
                <tr>
                    <th>{{ labelHeader }}</th>
                    <th class="data-table__cell--number">{{ t('dashboard.table.orders') }}</th>
                    <th class="data-table__cell--number">{{ t('dashboard.table.turnover') }}</th>
                    <th class="data-table__cell--number">{{ t('dashboard.table.costOfGoods') }}</th>
                    <th class="data-table__cell--number">{{ t('dashboard.table.sellingCosts') }}</th>
                    <th class="data-table__cell--number">{{ t('dashboard.table.expenses') }}</th>
                    <th class="data-table__cell--number">{{ t('dashboard.table.urssaf') }}</th>
                    <th class="data-table__cell--number">{{ t('dashboard.table.result') }}</th>
                </tr>
            </template>
            <template #default="{ rows: pageRows }">
                <tr v-for="row in pageRows" :key="label(row)" :class="{ 'results-table__row--empty': isEmpty(row) }">
                    <td class="data-table__cell--wrap">{{ label(row) }}</td>
                    <td class="data-table__cell--number">{{ row.orderCount }}</td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="row.turnover + row.commissions" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="row.costOfGoods" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="row.supplies + row.consumedSupplies + row.channelCosts" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="row.expenses" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="row.urssaf + row.commissionContributions" /></td>
                    <td class="data-table__cell--number results-table__result"><MoneyAmount :cents="row.result" signed /></td>
                </tr>
            </template>
            <template v-if="total" #foot>
                <tr>
                    <td>{{ t('dashboard.table.total') }}</td>
                    <td class="data-table__cell--number">{{ total.orderCount }}</td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="total.turnover + total.commissions" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="total.costOfGoods" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="total.supplies + total.consumedSupplies + total.channelCosts" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="total.expenses" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="total.urssaf + total.commissionContributions" /></td>
                    <td class="data-table__cell--number"><MoneyAmount :cents="total.result" signed /></td>
                </tr>
            </template>
        </DataTable>
        <BaseButton v-if="collapsible && emptyCount > 0" variant="ghost" class="results-table__toggle" @click="showAll = !showAll">
            {{ showAll ? t('dashboard.table.hideEmpty') : t('dashboard.table.showAll', { count: rows.length }) }}
        </BaseButton>
    </div>
</template>

<style scoped>
.results-table__row--empty { color: var(--color-subtle); }
.results-table :deep(.data-table th),
.results-table :deep(.data-table td) { padding-inline: var(--space-3); }
.results-table__result { font-weight: 600; }
.results-table__toggle { margin-top: var(--space-2); }
</style>
