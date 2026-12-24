<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatPercent } from '../../../composables/useMoney.ts';
import { ratio } from '../../../composables/salesOverview.ts';
import type { ProductsReport } from '../../../types/productReport.ts';

defineProps<{ categories: ProductsReport['categories']; totals: ProductsReport['totals'] }>();
const { t, n } = useI18n();
const percent = (part: number, whole: number) => {
    const value = whole > 0 ? ratio(part, whole) : null;
    return value === null ? '' : formatPercent(value);
};
</script>

<template>
    <DataTable :items="categories" dense>
        <template #head>
            <tr>
                <th>{{ t('reports-overview.categories.category') }}</th>
                <th class="data-table__cell--number">{{ t('reports-overview.categories.units') }}</th>
                <th class="data-table__cell--number">{{ t('reports-overview.categories.revenue') }}</th>
                <th class="data-table__cell--number">{{ t('reports-overview.categories.revenueShare') }}</th>
                <th class="data-table__cell--number">{{ t('reports-overview.categories.margin') }}</th>
                <th class="data-table__cell--number">{{ t('reports-overview.categories.marginShare') }}</th>
                <th class="data-table__cell--number">{{ t('reports-overview.categories.marginRate') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="category in rows" :key="category.id">
                <td><span class="sales-by-category__name">{{ category.name }}</span></td>
                <td class="data-table__cell--number">{{ n(category.units) }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="category.revenue" /></td>
                <td class="data-table__cell--number">{{ percent(category.revenue, totals.revenue) }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="category.margin" /></td>
                <td class="data-table__cell--number">{{ percent(category.margin, totals.margin) }}</td>
                <td class="data-table__cell--number">{{ percent(category.margin, category.revenue) }}</td>
            </tr>
        </template>
        <template #foot>
            <tr class="sales-by-category__total">
                <td>{{ t('reports-overview.categories.total') }}</td>
                <td class="data-table__cell--number">{{ n(totals.units) }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="totals.revenue" /></td>
                <td class="data-table__cell--number">{{ percent(totals.revenue, totals.revenue) }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="totals.margin" /></td>
                <td class="data-table__cell--number">{{ percent(totals.margin, totals.margin) }}</td>
                <td class="data-table__cell--number">{{ percent(totals.margin, totals.revenue) }}</td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.sales-by-category__name { display: block; min-width: 10rem; overflow-wrap: anywhere; }
.sales-by-category__total { font-weight: 600; }
</style>
