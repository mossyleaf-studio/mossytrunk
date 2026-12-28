<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import EventComparison from '../components/events/EventComparison.vue';
import EventList from '../components/events/EventList.vue';
import EventEditor from '../components/events/EventEditor.vue';
import UnconfirmedEventList from '../components/events/UnconfirmedEventList.vue';
import { useEvents } from '../../application/useEvents.ts';
import { useUnconfirmedEvents } from '../../application/useUnconfirmedEvents.ts';
import { takeQuery } from '../../application/useQueryState.ts';
import { useSaved } from '../../application/useSaved.ts';

const { loadError, upcoming, past, load: loadConfirmed, create } = useEvents();
const { unconfirmed, loadError: unconfirmedError, load: loadUnconfirmed } = useUnconfirmedEvents();
const load = () => Promise.all([loadConfirmed(), loadUnconfirmed()]);
const { t } = useI18n();
const done = useSaved({ reload: load });
const modalOpen = ref(takeQuery('new') !== null);

async function onSaved(name: string) {
    modalOpen.value = false;
    await done(t('events.page.created', { name }));
}

onMounted(load);
</script>

<template>
    <AppLayout :title="t('events.page.title')">
        <template #actions>
            <BaseButton variant="secondary" href="/events/calendar">{{ t('events.calendar.title') }}</BaseButton>
            <BaseButton @click="modalOpen = true">{{ t('events.page.new') }}</BaseButton>
        </template>

        <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
        <div v-else class="events-page">
            <BaseCard :title="t('events.page.upcoming')">
                <EventList :events="upcoming" :empty-message="t('events.page.noUpcoming')" />
            </BaseCard>

            <BaseCard v-if="unconfirmed.length || unconfirmedError" :title="t('events.page.unconfirmed')">
                <UnconfirmedEventList :events="unconfirmed" :error="unconfirmedError" @retry="loadUnconfirmed" />
            </BaseCard>

            <BaseCard :title="t('events.page.past')">
                <EmptyState v-if="past.length === 0">{{ t('events.page.noPast') }}</EmptyState>
                <EventComparison v-else :events="past" />
            </BaseCard>
        </div>

        <BaseModal v-model:open="modalOpen" :title="t('events.page.new')">
            <EventEditor :submit="create" @saved="onSaved" @cancel="modalOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.events-page { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
