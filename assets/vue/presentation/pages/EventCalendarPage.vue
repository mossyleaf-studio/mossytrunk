<script setup lang="ts">
import { computed, nextTick, onMounted, useTemplateRef } from 'vue';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import EventsLayout from '../components/events/EventsLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import IconButton from '../components/ui/IconButton.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import EventCalendar from '../components/events/EventCalendar.vue';
import { reducedMotion, slideAcross } from '../composables/slide.ts';
import { useCalendarEvents } from '../../application/useCalendarEvents.ts';
import { queryText } from '../../application/useQueryState.ts';
import { capitalize, formatLongMonth } from '../../i18n/useDate.ts';
import { monthOf, PERIOD_STEP, periodOf, shiftMonth, type Period } from '../../domain/eventCalendar.ts';
import { daysBetween, localDay } from '../../domain/days.ts';

const { t } = useI18n();
const { events, loadError, load } = useCalendarEvents();
const today = localDay();
const from = queryText('from');
const period = computed(() => periodOf(monthOf(from.value, today)));
const board = useTemplateRef<HTMLElement>('board');

const opening = today.slice(0, 7);

function nearest(was: Period, now: Period) {
    const drawn = `${shiftMonth(now.month, was.month < now.month ? -PERIOD_STEP : PERIOD_STEP)}-01`;

    return (was.month < now.month) === (was.start < drawn) ? drawn : was.start;
}

const move = (months: number) => show(shiftMonth(period.value.month, months));

async function show(month: string) {
    const was = period.value;
    from.value = month === opening ? '' : month;
    await nextTick();
    if (!reducedMotion()) slideAcross(board.value?.querySelectorAll<HTMLElement>('.event-calendar__slide') ?? [], (100 * daysBetween(nearest(was, period.value), period.value.start)) / period.value.days);
}

onMounted(load);
</script>

<template>
    <EventsLayout view="calendar" :reload="load">
        <LoadFailure v-if="loadError" :error="loadError" @retry="load" />
        <BaseCard v-else-if="events">
            <EmptyState v-if="!events.length">{{ t('events.calendar.none') }} <a href="/events">{{ t('events.calendar.toEvents') }}</a></EmptyState>
            <div v-else ref="board" class="event-calendar-page">
                <div class="event-calendar-page__period">
                    <h2 class="event-calendar-page__months" aria-live="polite">{{ capitalize(t('events.calendar.period', { from: formatLongMonth(period.start), to: formatLongMonth(period.end) })) }}</h2>
                    <div class="event-calendar-page__steps">
                        <IconButton variant="bordered" :icon="ChevronLeft" :label="t('events.calendar.previous', { n: PERIOD_STEP })" @click="move(-PERIOD_STEP)" />
                        <BaseButton variant="secondary" :disabled="period.month === opening" @click="show(opening)">{{ t('events.calendar.today') }}</BaseButton>
                        <IconButton variant="bordered" :icon="ChevronRight" :label="t('events.calendar.next', { n: PERIOD_STEP })" @click="move(PERIOD_STEP)" />
                    </div>
                </div>
                <EventCalendar :events="events" :period="period" :today="today" />
            </div>
        </BaseCard>
    </EventsLayout>
</template>

<style scoped>
.event-calendar-page { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.event-calendar-page__period { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); }
.event-calendar-page__months { margin: 0; min-width: 0; font-size: var(--font-size-lg); }
.event-calendar-page__steps { display: flex; align-items: stretch; gap: var(--space-2); }
</style>
