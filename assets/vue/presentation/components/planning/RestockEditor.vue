<script setup lang="ts">
import { onMounted } from 'vue';
import RestockForm from './RestockForm.vue';
import { useEvents } from '../../../application/useEvents.ts';
import { useRestockWrites } from '../../../application/useRestockWrites.ts';
import { useSuppliers } from '../../../application/useSuppliers.ts';
import type { Restock, RestockPayload } from '../../../domain/planning.ts';

const props = defineProps<{ restock?: Restock; event?: { id: string; name: string } }>();
const emit = defineEmits<{ saved: [supplier: string]; cancel: [] }>();

const { suppliers, loadError: suppliersError, load: loadSuppliers, saveAndReload } = useSuppliers();
const { events, loaded: eventsLoaded, loadError: eventsError, load: loadEvents } = useEvents();
const { save } = useRestockWrites();
const submit = (payload: RestockPayload) => save(props.restock?.id, payload);

onMounted(() => Promise.all([loadSuppliers(), props.event ? null : loadEvents()]));
</script>

<template>
    <RestockForm
        :restock="restock"
        :event="event"
        :suppliers="suppliers"
        :suppliers-error="suppliersError ?? undefined"
        :save-supplier="saveAndReload"
        :events="events"
        :events-loaded="eventsLoaded && !eventsError"
        :events-error="eventsError ?? undefined"
        :submit="submit"
        @retry-suppliers="loadSuppliers"
        @retry-events="loadEvents"
        @saved="emit('saved', $event)"
        @cancel="emit('cancel')"
    />
</template>
