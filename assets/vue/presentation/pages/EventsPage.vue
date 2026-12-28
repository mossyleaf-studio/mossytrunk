<script setup lang="ts">
import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../components/ui/BaseCard.vue';
import EventsLayout from '../components/events/EventsLayout.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import EventComparison from '../components/events/EventComparison.vue';
import EventList from '../components/events/EventList.vue';
import UnconfirmedEventList from '../components/events/UnconfirmedEventList.vue';
import { useEvents } from '../../application/useEvents.ts';
import { useUnconfirmedEvents } from '../../application/useUnconfirmedEvents.ts';

const { loadError, upcoming, past, load: loadConfirmed } = useEvents();
const { unconfirmed, loadError: unconfirmedError, load: loadUnconfirmed } = useUnconfirmedEvents();
const load = () => Promise.all([loadConfirmed(), loadUnconfirmed()]);
const { t } = useI18n();
onMounted(load);
</script>

<template>
    <EventsLayout view="list" :reload="load">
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
    </EventsLayout>
</template>

<style scoped>
.events-page { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
