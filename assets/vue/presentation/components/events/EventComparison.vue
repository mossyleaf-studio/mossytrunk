<script setup lang="ts">
import { toRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { PackageSearch } from '@lucide/vue';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import SortableHeader from '../ui/SortableHeader.vue';
import SortButton from '../ui/SortButton.vue';
import KeptShareTrack from '../reporting/KeptShareTrack.vue';
import { prorate } from '../../../domain/cents.ts';
import { formatDate } from '../../../i18n/useDate.ts';
import { formatRatio } from '../../../i18n/useMoney.ts';
import { useSort } from '../../composables/useSort.ts';
import type { EventSummary } from '../../../domain/event.ts';

const props = defineProps<{
    events: EventSummary[];
}>();

const { t } = useI18n();

const margin = (event: EventSummary) => (event.turnover ? event.result / event.turnover : null);
const perDay = (event: EventSummary) => prorate(event.result, 1, event.days);

const columns = {
    name: (event: EventSummary) => event.name,
    startDate: (event: EventSummary) => event.startDate,
    days: (event: EventSummary) => event.days,
    orderCount: (event: EventSummary) => event.orderCount,
    turnover: (event: EventSummary) => event.turnover,
    expensesTotal: (event: EventSummary) => event.expensesTotal,
    result: (event: EventSummary) => event.result,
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
                <th :aria-sort="ariaSort('name') === 'none' ? ariaSort('startDate') : ariaSort('name')">
                    <span class="event-comparison__sorts">
                        <SortButton :sort="ariaSort('name')" @sort="sortBy('name')">{{ t('events.comparison.event') }}</SortButton>
                        <SortButton :sort="ariaSort('startDate')" @sort="sortBy('startDate')">{{ t('events.comparison.date') }}</SortButton>
                    </span>
                </th>
                <SortableHeader :sort="ariaSort('days')" numeric @sort="sortBy('days')">{{ t('events.comparison.days') }}</SortableHeader>
                <SortableHeader v-for="header in headers" :key="header.key" :sort="ariaSort(header.key)" numeric @sort="sortBy(header.key)">{{ t(header.label) }}</SortableHeader>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="event in rows" :key="event.id">
                <td class="data-table__cell--truncate data-table__cell--wrap event-comparison__event">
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
                    <span class="event-comparison__date">{{ formatDate(event.startDate) }}</span>
                </td>
                <td class="data-table__cell--number"><span class="event-comparison__caption" aria-hidden="true">{{ t('events.comparison.days') }}</span>{{ event.days }}</td>
                <td class="data-table__cell--number"><span class="event-comparison__caption" aria-hidden="true">{{ t('events.comparison.orders') }}</span>{{ event.orderCount }}</td>
                <td class="data-table__cell--number"><span class="event-comparison__caption" aria-hidden="true">{{ t('events.comparison.turnover') }}</span><MoneyAmount :cents="event.turnover" /></td>
                <td class="data-table__cell--number"><span class="event-comparison__caption" aria-hidden="true">{{ t('events.comparison.expenses') }}</span><MoneyAmount :cents="event.expensesTotal" /></td>
                <td class="data-table__cell--number event-comparison__result"><span class="event-comparison__caption" aria-hidden="true">{{ t('events.comparison.result') }}</span><MoneyAmount :cents="event.result" signed :data-test="`event-result-${event.id}`" /></td>
                <td class="data-table__cell--number">
                    <span class="event-comparison__caption" aria-hidden="true">{{ t('events.comparison.margin') }}</span>
                    <span class="event-comparison__margin">
                        <KeptShareTrack :result="event.result" :turnover="event.turnover" class="event-comparison__track" />
                        {{ formatRatio(event.result, event.turnover) }}
                    </span>
                </td>
                <td class="data-table__cell--number"><span class="event-comparison__caption" aria-hidden="true">{{ t('events.comparison.perDay') }}</span><MoneyAmount :cents="perDay(event)" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.event-comparison__event { --column-max: 11rem; min-width: 10rem; }
.event-comparison__sorts { display: flex; flex-wrap: wrap; column-gap: var(--space-3); }
.event-comparison :deep(th),
.event-comparison :deep(td) { padding: var(--space-1); }
.event-comparison :deep(th button) { white-space: normal; text-align: left; }
.event-comparison :deep(th.data-table__cell--number button) { text-align: right; }
.event-comparison__title { display: flex; align-items: center; gap: var(--space-1); }
.event-comparison__date { display: block; color: var(--color-muted); font-size: var(--font-size-xs); white-space: nowrap; }
.event-comparison__result { font-weight: 600; }
.event-comparison__margin { display: inline-flex; flex-direction: column; align-items: flex-end; gap: var(--space-1); }
.event-comparison__track { width: 3rem; height: 0.375rem; }
.event-comparison__missing { flex: none; color: var(--color-warning); }
.event-comparison__caption { display: none; }

@media (max-width: 40rem) {
    .event-comparison :deep(:is(table, thead, tbody, td)) { display: block; min-width: 0; }
    .event-comparison :deep(thead tr) { display: flex; flex-wrap: wrap; column-gap: var(--space-2); padding-inline: var(--space-2); border-bottom: 0.0625rem solid var(--color-border-strong); }
    .event-comparison.data-table :deep(th) { position: static; height: auto; padding: var(--space-2) var(--space-1); border: 0; box-shadow: none; }
    .event-comparison :deep(tbody tr) { display: block; padding-block: var(--space-2); border-bottom: 0.0625rem solid var(--color-border); }
    .event-comparison.data-table :deep(td) { height: auto; padding: var(--space-1) var(--space-3); border: 0; }
    .event-comparison.data-table :deep(td.data-table__cell--number) { display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; column-gap: var(--space-3); }
    .event-comparison.data-table :deep(td.event-comparison__event) { max-width: none; min-width: 0; overflow: visible; white-space: normal; }
    .event-comparison :deep(:is(.data-table__name, .data-table__code)) { overflow: visible; white-space: normal; overflow-wrap: anywhere; }
    .event-comparison__title > a { min-width: 0; }
    .event-comparison__caption { display: inline; margin-right: auto; color: var(--color-muted); font-weight: 400; }
}
</style>
