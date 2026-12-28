<script setup lang="ts">
import { computed, nextTick, onMounted, useTemplateRef } from 'vue';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BackLink from '../components/ui/BackLink.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import IconButton from '../components/ui/IconButton.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import EventCalendar from '../components/events/EventCalendar.vue';
import { reducedMotion, slideAcross } from '../composables/slide.ts';
import { useCalendarEvents } from '../../application/useCalendarEvents.ts';
import { listUrl, queryText } from '../../application/useQueryState.ts';
import { formatLongMonth } from '../../i18n/useDate.ts';
import { monthOf, PERIOD_STEP, periodOf, shiftMonth } from '../../domain/eventCalendar.ts';
import { daysBetween, localDay } from '../../domain/days.ts';

const { t } = useI18n();
const { events, loadError, load } = useCalendarEvents();
const today = localDay();
const from = queryText('from');
const period = computed(() => periodOf(monthOf(from.value, today)));
const board = useTemplateRef<HTMLElement>('board');

async function move(months: number) {
    const was = period.value.start;
    const month = shiftMonth(period.value.month, months);
    from.value = month === today.slice(0, 7) ? '' : month;
    await nextTick();
    if (!reducedMotion()) slideAcross(board.value?.querySelectorAll<HTMLElement>('.event-calendar__slide') ?? [], (100 * daysBetween(was, period.value.start)) / period.value.days);
}

onMounted(load);
</script>

<template>
    <AppLayout :title="t('events.calendar.title')">
        <template #back><BackLink :href="listUrl('/events')">{{ t('events.calendar.back') }}</BackLink></template>

        <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
        <BaseCard v-else-if="events">
            <EmptyState v-if="!events.length">{{ t('events.calendar.none') }} <a href="/events">{{ t('events.calendar.toEvents') }}</a></EmptyState>
            <div v-else ref="board" class="event-calendar-page">
                <div class="event-calendar-page__period">
                    <IconButton :icon="ChevronLeft" :label="t('events.calendar.previous', { n: PERIOD_STEP })" @click="move(-PERIOD_STEP)" />
                    <p class="event-calendar-page__months" aria-live="polite">{{ t('events.calendar.period', { from: formatLongMonth(period.start), to: formatLongMonth(period.end) }) }}</p>
                    <IconButton :icon="ChevronRight" :label="t('events.calendar.next', { n: PERIOD_STEP })" @click="move(PERIOD_STEP)" />
                </div>
                <EventCalendar :events="events" :period="period" :today="today" />
            </div>
        </BaseCard>
    </AppLayout>
</template>

<style scoped>
.event-calendar-page { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.event-calendar-page__period { display: flex; align-items: center; justify-content: center; gap: var(--space-3); }
.event-calendar-page__months { margin: 0; min-width: 0; font-weight: 600; text-align: center; }
</style>
