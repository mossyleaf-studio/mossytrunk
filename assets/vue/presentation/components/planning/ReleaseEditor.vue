<script setup lang="ts">
import { onMounted } from 'vue';
import ReleaseForm from './ReleaseForm.vue';
import { useTargetEvents } from '../../../application/useTargetEvents.ts';
import { usePlanningSettings } from '../../../application/usePlanningSettings.ts';
import { useReleaseWrites } from '../../../application/useReleaseWrites.ts';
import type { Release, ReleaseOwner, ReleasePayload } from '../../../domain/planning.ts';

const props = defineProps<{ owner: Pick<ReleaseOwner, 'kind' | 'id'>; release?: Release | null | undefined }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();

const { settings, loadError: settingsError, load: loadSettings } = usePlanningSettings();
const { events, unconfirmed, loaded: eventsLoaded, loadError: eventsError, load: loadEvents } = useTargetEvents();
const { plan, replan } = useReleaseWrites();
const submit = (payload: ReleasePayload) => (props.release ? replan(props.release.id, payload) : plan(props.owner, payload));

onMounted(() => Promise.all([loadEvents(), props.release ? null : loadSettings()]));
</script>

<template>
    <ReleaseForm
        :release="release"
        :settings="settings"
        :settings-error="settingsError"
        :events-error="eventsError"
        :events="events"
        :unconfirmed="unconfirmed"
        :events-loaded="eventsLoaded"
        :submit="submit"
        @retry-settings="loadSettings"
        @retry-events="loadEvents"
        @saved="emit('saved')"
        @cancel="emit('cancel')"
    />
</template>
