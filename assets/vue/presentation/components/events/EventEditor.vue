<script setup lang="ts">
import { onMounted } from 'vue';
import EventForm from './EventForm.vue';
import { usePlanningSettings } from '../../../application/usePlanningSettings.ts';
import type { EventDetail, EventPayload } from '../../../domain/event.ts';

defineProps<{ event?: EventDetail; submit: (payload: EventPayload) => Promise<unknown> }>();
const emit = defineEmits<{ saved: [name: string]; cancel: [] }>();

const { settings, loadError, load } = usePlanningSettings();

onMounted(load);
</script>

<template>
    <EventForm
        :event="event"
        :submit="submit"
        :workspace-margin="settings?.readyDaysBefore"
        :settings-error="loadError ?? undefined"
        @retry-settings="load"
        @saved="emit('saved', $event)"
        @cancel="emit('cancel')"
    />
</template>
