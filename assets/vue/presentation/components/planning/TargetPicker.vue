<script setup lang="ts">
import { oneOf } from '../../../domain/choices.ts';
import { computed, useTemplateRef, watch } from 'vue';
import { RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { CircleDashed } from '@lucide/vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import ReadyByBox from './ReadyByBox.vue';
import { isCalledOff } from '../../../domain/eventApplication.ts';
import { formatDateRange, formatLongMonth } from '../../../i18n/useDate.ts';
import FormField from '../ui/FormField.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import RadioCard from '../ui/RadioCard.vue';
import { eventChoices, releaseEventOptions } from '../../../domain/event.ts';
import type { TargetMoment } from '../../../domain/target.ts';
import type { EventSummary } from '../../../domain/event.ts';
import type { EventRef, UnconfirmedEvent } from '../../../domain/eventApplication.ts';
import EventMarks from './EventMarks.vue';

const props = withDefaults(defineProps<{
    label: string;
    dayLabel: string;
    event?: EventRef | null | undefined;
    events: EventSummary[];
    unconfirmed?: UnconfirmedEvent[] | undefined;
    eventsLoaded?: boolean | undefined;
    loadError?: Error | null | undefined;
    disabled?: boolean | undefined;
}>(), { event: null, eventsLoaded: false, loadError: null, unconfirmed: () => [] });
const emit = defineEmits<{ retry: [] }>();
const moment = defineModel<TargetMoment>('moment', { required: true });
const day = defineModel<string>('day', { default: '' });
const eventId = defineModel<string>('eventId', { default: '' });
const { t } = useI18n();
const MOMENTS = ['day', 'event'] as const;

const own = computed(() => {
    const chosen = props.event;
    if (!chosen) return null;
    const known = [...eventChoices(props.events, []), ...props.unconfirmed].find((event) => event.id === chosen.id);

    return known ?? { ...chosen, location: '', startDate: chosen.start, endDate: chosen.end, timing: 'past' as const };
});
const offered = computed(() => releaseEventOptions(eventChoices(props.events, props.unconfirmed), own.value));
const chosen = computed(() => offered.value.find((event) => event.id === eventId.value));
const placeAndDates = (event: { location: string; startDate: string; endDate: string; approximate: boolean }) => [
    event.location,
    event.approximate ? t('planning.form.approximateDates', { month: formatLongMonth(event.startDate) }) : formatDateRange(event.startDate, event.endDate),
].filter(Boolean).join(', ');

const frame = useTemplateRef<HTMLElement>('frame');
watch([frame, () => offered.value.length], () => {
    const selected = frame.value?.querySelector<HTMLElement>('[data-state="checked"]');
    if (frame.value && selected) frame.value.scrollTop = selected.offsetTop - (frame.value.clientHeight - selected.offsetHeight) / 2;
}, { flush: 'post' });
</script>

<template>
    <LoadFailure v-if="loadError" :error="loadError" @retry="emit('retry')" />
    <FormField as="group" :label="label">
        <RadioGroupRoot :model-value="moment" @update:model-value="moment = oneOf(MOMENTS, $event, moment)" class="target-picker" :aria-label="label">
            <RadioCard value="day">{{ t('planning.form.onDay') }}</RadioCard>
            <RadioCard value="event">{{ t('planning.form.onEvent') }}</RadioCard>
        </RadioGroupRoot>
    </FormField>
    <Transition name="reveal">
        <div v-if="moment === 'day'" class="reveal">
            <div>
                <FormField as="group" :label="dayLabel">
                    <BaseDatePicker :disabled="disabled" required v-model="day" />
                </FormField>
            </div>
        </div>
    </Transition>
    <Transition name="reveal">
        <div v-if="moment === 'event'" class="reveal">
            <div>
                <FormField as="group" :label="t('planning.form.event')" :hint="eventsLoaded && !offered.length ? t('planning.form.noEvent') : undefined">
                    <div v-if="offered.length" ref="frame" :class="['target-picker__frame', { 'target-picker__frame--scrolls': offered.length > 6 }]">
                        <RadioGroupRoot :model-value="eventId" @update:model-value="eventId = String($event)" class="target-picker__events" :aria-label="t('planning.form.event')">
                            <RadioCard v-for="option in offered" :key="option.id" :value="option.id" :dot="false" class="target-picker__event">
                                <span class="target-picker__text"><span class="target-picker__name">{{ option.name }}</span>{{ ' ' }}<span class="target-picker__meta">{{ placeAndDates(option) }}</span></span>
                                <EventMarks v-if="isCalledOff(option.status)" :status="option.status" />
                                <StatusBadge v-else-if="option.status !== 'confirmed'" :icon="CircleDashed">{{ t('planning.mark.unconfirmed') }}</StatusBadge>
                            </RadioCard>
                        </RadioGroupRoot>
                    </div>
                    <ReadyByBox v-if="chosen" :event-id="chosen.id" />
                </FormField>
            </div>
        </div>
    </Transition>
</template>

<style scoped>
.target-picker { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.target-picker__frame { position: relative; padding: var(--space-1); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); }
.target-picker__frame--scrolls { max-height: 16rem; overflow-y: auto; }
.target-picker__events { display: flex; flex-direction: column; gap: var(--space-1); }
.target-picker__frame :deep(.target-picker__event) { align-items: center; border: 0; }
.target-picker__frame :deep(.target-picker__event:hover:not([data-disabled])) { background: var(--color-bg); }
.target-picker__text { display: flex; flex: 1; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.target-picker__name { font-weight: 500; }
.target-picker__meta { color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
