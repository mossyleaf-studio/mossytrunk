<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { CalendarDays, ClipboardList, ExternalLink, MapPin, Star, Users } from '@lucide/vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { applicationTexts, attendanceText, eventDates, priorityText, STATUS_TONES } from './eventTexts.ts';
import { type EventDetail } from '../../../domain/event.ts';
import { hasApplication } from '../../../domain/eventApplication.ts';

const props = defineProps<{ event: EventDetail }>();
const { t } = useI18n();
const unconfirmed = computed(() => props.event.status !== 'confirmed');
const applications = computed(() => (unconfirmed.value || hasApplication(props.event) ? applicationTexts(props.event) : []));
</script>

<template>
    <Transition name="status-fade">
        <span v-if="unconfirmed" :key="event.status" class="event-header__item">
            <StatusBadge :tone="STATUS_TONES[event.status]">{{ t(`events.status.${event.status}`) }}</StatusBadge>
        </span>
    </Transition>
    <span v-if="event.location" class="event-header__item"><MapPin size="1rem" aria-hidden="true" /> {{ event.location }}</span>
    <span class="event-header__item">
        <CalendarDays size="1rem" aria-hidden="true" /> {{ eventDates(event) }}
    </span>
    <span v-if="event.priority > 0" class="event-header__item"><Star size="1rem" aria-hidden="true" /> {{ priorityText(event.priority) }}</span>
    <span v-if="event.attendance !== null" class="event-header__item"><Users size="1rem" aria-hidden="true" /> {{ attendanceText(event.attendance) }}</span>
    <span v-for="text in applications" :key="text" class="event-header__item"><ClipboardList size="1rem" aria-hidden="true" /> {{ text }}</span>
    <a v-if="event.applicationLink" class="event-header__item" :href="event.applicationLink" target="_blank" rel="noopener noreferrer">
        <ExternalLink size="1rem" aria-hidden="true" /> {{ t('events.application.link') }}
    </a>
</template>

<style scoped>
.event-header__item { display: inline-flex; align-items: center; gap: var(--space-2); max-width: 100%; margin-right: var(--space-5); overflow-wrap: anywhere; }
.event-header__item svg { flex: none; }
</style>
