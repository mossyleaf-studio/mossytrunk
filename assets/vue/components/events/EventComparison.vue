<script setup>
import { toRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { PackageSearch } from '@lucide/vue';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import SortableHeader from '../ui/SortableHeader.vue';
import KeptShareTrack from '../reporting/KeptShareTrack.vue';
import { prorate } from '../../composables/cents.ts';
import { formatDate } from '../../composables/useDate.js';
import { formatRatio } from '../../composables/useMoney.ts';
import { useSort } from '../../composables/useSort.js';

const props = defineProps({
    events: { type: Array, required: true },
});

const { t } = useI18n();

const margin = (event) => (event.turnover ? event.result / event.turnover : null);
const perDay = (event) => prorate(event.result, 1, event.days);

const columns = {
    name: (event) => event.name,
    startDate: (event) => event.startDate,
    days: (event) => event.days,
    orderCount: (event) => event.orderCount,
    turnover: (event) => event.turnover,
    expensesTotal: (event) => event.expensesTotal,
    result: (event) => event.result,
    margin,
    perDay,
};

const { sorted, sortBy, ariaSort } = useSort(toRef(props, 'events'), columns, 'startDate');

const headers = [
    { key: 'orderCount', label: 'events.comparison.orders' },
    { key: 'turnover', label: 'events.comparison.turnover' },
    { key: 'expensesTotal', label: 'events.comparison.expenses' },
    { key: 'result', label: 'events.comparison.result' },
    { key: 'margin', label: 'events.comparison.margin' },
    { key: 'perDay', label: 'events.comparison.perDay' },
];
</script>

<template>
    <DataTable remember-page :items="sorted" class="event-comparison">
        <template #head>
            <tr>
                <SortableHeader :sort="ariaSort('name')" @sort="sortBy('name')">{{ t('events.comparison.event') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('startDate')" @sort="sortBy('startDate')">{{ t('events.comparison.date') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('days')" numeric @sort="sortBy('days')">{{ t('events.comparison.days') }}</SortableHeader>
                <SortableHeader v-for="header in headers" :key="header.key" :sort="ariaSort(header.key)" numeric @sort="sortBy(header.key)">{{ t(header.label) }}</SortableHeader>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="event in rows" :key="event.id">
                <td class="data-table__cell--truncate event-comparison__event">
                    <span class="event-comparison__title">
                        <a class="data-table__name" :href="`/events/${event.id}`" :title="event.name">{{ event.name }}</a>
                        <PackageSearch
                            v-if="event.unexplainedUnits > 0"
                            class="event-comparison__missing"
                            size="0.875rem"
                            role="img"
                            :aria-label="t('events.comparison.missingOrder', { units: event.unexplainedUnits })"
                        />
                    </span>
                    <span class="data-table__code" :title="event.location">{{ event.location }}</span>
                </td>
                <td class="event-comparison__date">{{ formatDate(event.startDate) }}</td>
                <td class="data-table__cell--number">{{ event.days }}</td>
                <td class="data-table__cell--number">{{ event.orderCount }}</td>
                <td class="data-table__cell--number"><MoneyAmount :cents="event.turnover" /></td>
                <td class="data-table__cell--number"><MoneyAmount :cents="event.expensesTotal" /></td>
                <td class="data-table__cell--number event-comparison__result"><MoneyAmount :cents="event.result" signed :data-test="`event-result-${event.id}`" /></td>
                <td class="data-table__cell--number">
                    <span class="event-comparison__margin">
                        <KeptShareTrack :result="event.result" :turnover="event.turnover" class="event-comparison__track" />
                        {{ formatRatio(event.result, event.turnover) }}
                    </span>
                </td>
                <td class="data-table__cell--number"><MoneyAmount :cents="perDay(event)" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.event-comparison__event { --column-max: 14rem; min-width: 10rem; }
.event-comparison__title { display: flex; align-items: center; gap: var(--space-1); }
.event-comparison__date { white-space: nowrap; }
.event-comparison__result { font-weight: 600; }
.event-comparison__margin { display: inline-flex; align-items: center; gap: var(--space-2); }
.event-comparison__track { width: 3rem; height: 0.375rem; }
.event-comparison__missing { flex: none; color: var(--color-warning); }
</style>
