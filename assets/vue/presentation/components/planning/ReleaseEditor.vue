<script setup lang="ts">
import { onMounted } from 'vue';
import ReleaseForm from './ReleaseForm.vue';
import { useEvents } from '../../../application/useEvents.ts';
import { usePlanningSettings } from '../../../application/usePlanningSettings.ts';
import { useReleaseWrites } from '../../../application/useReleaseWrites.ts';
import type { Release, ReleaseOwner, ReleasePayload } from '../../../domain/planning.ts';

const props = defineProps<{ owner: Pick<ReleaseOwner, 'kind' | 'id'>; release?: Release }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();

const { settings, loadError: settingsError, load: loadSettings } = usePlanningSettings();
const { events, loaded: eventsLoaded, loadError: eventsError, load: loadEvents } = useEvents();
const { plan, replan } = useReleaseWrites();
const submit = (payload: ReleasePayload) => (props.release ? replan(props.release.id, payload) : plan(props.owner, payload));

onMounted(() => Promise.all([loadEvents(), props.release ? null : loadSettings()]));
</script>

<template>
    <ReleaseForm
        :release="release"
        :settings="settings ?? undefined"
        :settings-error="settingsError ?? undefined"
        :events="events"
        :events-loaded="eventsLoaded && !eventsError"
        :events-error="eventsError ?? undefined"
        :submit="submit"
        @retry-settings="loadSettings"
        @retry-events="loadEvents"
        @saved="emit('saved')"
        @cancel="emit('cancel')"
    />
</template>
