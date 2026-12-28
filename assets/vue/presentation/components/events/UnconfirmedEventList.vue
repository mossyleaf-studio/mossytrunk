<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { applicationTexts, eventDates, priorityText, STATUS_TONES } from './eventTexts.ts';
import type { UnconfirmedEvent } from '../../../domain/eventApplication.ts';

defineProps<{ events: UnconfirmedEvent[]; error: Error | null }>();
const emit = defineEmits<{ retry: [] }>();

const { t } = useI18n();
</script>

<template>
    <DataTable fit :items="events" :error="error" class="unconfirmed-list" @retry="emit('retry')">
        <template #head>
            <tr>
                <th>{{ t('events.unconfirmed.status') }}</th>
                <th>{{ t('events.list.event') }}</th>
                <th>{{ t('events.unconfirmed.applications') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-for="event in rows" :key="event.id">
                <td><StatusBadge :tone="STATUS_TONES[event.status]">{{ t(`events.status.${event.status}`) }}</StatusBadge></td>
                <td class="data-table__cell--wrap unconfirmed-list__what">
                    <a class="unconfirmed-list__link" :href="`/events/${event.id}`">{{ event.name }}</a>
                    <span class="unconfirmed-list__meta">{{ event.location }}, {{ eventDates(event) }}</span>
                    <span v-if="event.priority > 0" class="unconfirmed-list__priority">{{ priorityText(event.priority) }}</span>
                </td>
                <td class="data-table__cell--wrap">
                    <span v-for="text in applicationTexts(event)" :key="text" class="unconfirmed-list__line">{{ text }}</span>
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.unconfirmed-list__what { overflow-wrap: anywhere; }
.unconfirmed-list__link { display: block; color: inherit; font-family: var(--font-display); font-size: var(--font-size-xl); line-height: 1.25; }
.unconfirmed-list__meta { color: var(--color-muted); font-size: var(--font-size-md); }
.unconfirmed-list__priority { display: block; font-size: var(--font-size-md); font-weight: 600; }
.unconfirmed-list__line { display: block; }

.unconfirmed-list.data-table :deep(td) { padding-block: var(--space-2); }

@media (max-width: 40rem) {
    .unconfirmed-list :deep(:is(table, tbody, tr, td)) { display: block; }
    .unconfirmed-list :deep(thead) { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .unconfirmed-list :deep(tr) { padding-block: var(--space-2); border-bottom: 0.0625rem solid var(--color-border); }
    .unconfirmed-list.data-table :deep(td) { height: auto; padding: var(--space-1) var(--space-3); border: 0; }
    .unconfirmed-list__link { font-size: var(--font-size-lg); }
}
</style>
