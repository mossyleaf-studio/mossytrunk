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
        :submit="submit"
        v-bind="{ ...(event ? { event } : {}), ...(settings ? { workspaceMargin: settings.readyDaysBefore } : {}), ...(loadError ? { settingsError: loadError } : {}) }"
        @retry-settings="load"
        @saved="emit('saved', $event)"
        @cancel="emit('cancel')"
    />
</template>
