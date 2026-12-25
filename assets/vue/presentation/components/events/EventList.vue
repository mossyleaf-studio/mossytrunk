<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatDateSpan, fromToday } from '../../../i18n/useDate.ts';
import type { EventSummary } from '../../../domain/event.ts';

withDefaults(defineProps<{
    events: EventSummary[];
    emptyMessage?: string | null | undefined;
}>(), { emptyMessage: null });

const { t } = useI18n();
</script>

<template>
    <EmptyState v-if="events.length === 0">{{ emptyMessage ?? t('events.list.empty') }}</EmptyState>
    <DataTable v-else fit :items="events" class="event-list">
        <template #head>
            <tr>
                <th>{{ t('events.list.when') }}</th>
                <th>{{ t('events.list.event') }}</th>
                <th class="data-table__cell--number">{{ t('events.list.committedExpenses') }}</th>
                <th class="data-table__cell--number">{{ t('events.list.result') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="event in rows" :key="event.id">
                <td :class="['event-list__when', { 'event-list__when--ongoing': event.timing === 'ongoing' }]">
                    <span class="event-list__countdown">{{ event.timing === 'ongoing' ? t('events.list.ongoing') : fromToday(event.startDate) }}</span>
                </td>
                <td class="data-table__cell--wrap event-list__what">
                    <a class="event-list__link" :href="`/events/${event.id}`">
                        <span class="event-list__name">{{ event.name }}</span>
                        <span class="event-list__meta">{{ event.location }}, {{ formatDateSpan(event.startDate, event.endDate) }}</span>
                    </a>
                </td>
                <td class="data-table__cell--number"><MoneyAmount :cents="event.expensesTotal" /></td>
                <td class="data-table__cell--number"><MoneyAmount v-if="event.orderCount > 0" :cents="event.result" signed :data-test="`event-result-${event.id}`" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.event-list__what { min-width: 11rem; }
.event-list__when { color: var(--color-muted); font-size: var(--font-size-md); font-variant-numeric: tabular-nums; white-space: nowrap; }
.event-list__countdown { display: inline-block; min-width: 7ch; }
.event-list__when--ongoing { color: var(--color-accent-strong); font-weight: 600; }
.event-list__link { display: flex; flex-direction: column; min-width: 0; padding: var(--space-2) 0; color: inherit; text-decoration: none; }
.event-list__link:hover .event-list__name { text-decoration: underline; text-underline-offset: 0.1875rem; }
.event-list__name { font-family: var(--font-display); font-size: var(--font-size-xl); line-height: 1.25; }
.event-list__meta { color: var(--color-muted); font-size: var(--font-size-md); }

@media (max-width: 40rem) {
    .event-list.data-table :is(th, td) { padding-inline: var(--space-1); }
    .event-list.data-table th { white-space: normal; }
    .event-list__when { white-space: normal; }
    .event-list__name { font-size: var(--font-size-lg); }
}
</style>
