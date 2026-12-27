<script setup lang="ts">
import { oneOf } from '../../../domain/choices.ts';
import { computed } from 'vue';
import { RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormField from '../ui/FormField.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import RadioCard from '../ui/RadioCard.vue';
import { releaseEventOptions } from '../../../domain/event.ts';
import type { TargetMoment } from '../../../domain/planning.ts';
import type { EventSummary } from '../../../domain/event.ts';

const props = withDefaults(defineProps<{
    label: string;
    dayLabel: string;
    event?: { id: string; name: string } | null | undefined;
    events: EventSummary[];
    eventsLoaded?: boolean | undefined;
    loadError?: Error | null | undefined;
}>(), { event: null, eventsLoaded: false, loadError: null });
const emit = defineEmits<{ retry: [] }>();
const moment = defineModel<TargetMoment>('moment', { required: true });
const day = defineModel<string>('day', { default: '' });
const eventId = defineModel<string>('eventId', { default: '' });
const { t } = useI18n();
const MOMENTS = ['day', 'event'] as const;

const eventOptions = computed(() => releaseEventOptions(props.events, props.event).map((event) => ({ value: event.id, label: event.name })));
</script>

<template>
    <LoadFailure v-if="loadError" :error="loadError" @retry="emit('retry')" />
    <RadioGroupRoot :model-value="moment" @update:model-value="moment = oneOf(MOMENTS, $event, moment)" class="target-picker" :aria-label="label">
        <RadioCard value="day">{{ t('planning.form.onDay') }}</RadioCard>
        <RadioCard value="event">{{ t('planning.form.onEvent') }}</RadioCard>
    </RadioGroupRoot>
    <FormField v-if="moment === 'day'" as="group" :label="dayLabel">
        <BaseDatePicker required v-model="day" />
    </FormField>
    <FormField v-else as="group" :label="t('planning.form.event')" :hint="eventsLoaded && !eventOptions.length ? t('planning.form.noEvent') : undefined">
        <BaseSelect v-model="eventId" :options="eventOptions" :aria-label="t('planning.form.event')" />
    </FormField>
</template>

<style scoped>
.target-picker { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
