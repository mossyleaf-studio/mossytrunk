<script setup lang="ts">
import { CalendarDays, MapPin } from '@lucide/vue';
import { formatDateSpan } from '../../../i18n/useDate.ts';
import type { EventSummary } from '../../../domain/event.ts';

defineProps<{
    event: Pick<EventSummary, 'startDate' | 'endDate' | 'location'>;
}>();
</script>

<template>
    <span v-if="event.location" class="event-header__item"><MapPin size="1rem" aria-hidden="true" /> {{ event.location }}</span>
    <span class="event-header__item">
        <CalendarDays size="1rem" aria-hidden="true" /> {{ formatDateSpan(event.startDate, event.endDate) }}
    </span>
</template>

<style scoped>
.event-header__item { display: inline-flex; align-items: center; gap: var(--space-2); max-width: 100%; margin-right: var(--space-5); overflow-wrap: anywhere; }
.event-header__item svg { flex: none; }
</style>
