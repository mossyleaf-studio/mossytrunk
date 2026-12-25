<script setup>
import { computed } from 'vue';
import { RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormField from '../ui/FormField.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import RadioCard from '../ui/RadioCard.vue';
import { releaseEventOptions } from '../../../domain/event.ts';

const props = defineProps({
    label: { type: String, required: true },
    dayLabel: { type: String, required: true },
    event: { type: Object, default: null },
    events: { type: Array, required: true },
    eventsLoaded: { type: Boolean, default: false },
    loadError: { type: Error, default: null },
});
const emit = defineEmits(['retry']);
const moment = defineModel('moment', { type: String, required: true });
const day = defineModel('day', { type: String, default: '' });
const eventId = defineModel('eventId', { type: String, default: '' });
const { t } = useI18n();

const eventOptions = computed(() => releaseEventOptions(props.events, props.event).map((event) => ({ value: event.id, label: event.name })));
</script>

<template>
    <LoadFailure v-if="loadError" :error="loadError" @retry="emit('retry')" />
    <RadioGroupRoot v-model="moment" class="target-picker" :aria-label="label">
        <RadioCard value="day">{{ t('planning.form.onDay') }}</RadioCard>
        <RadioCard value="event">{{ t('planning.form.onEvent') }}</RadioCard>
    </RadioGroupRoot>
    <FormField v-if="moment === 'day'" as="group" :label="dayLabel">
        <BaseDatePicker required v-model="day" />
    </FormField>
    <FormField v-else as="group" :label="t('planning.form.event')" :hint="eventsLoaded && !eventOptions.length ? t('planning.form.noEvent') : null">
        <BaseSelect v-model="eventId" :options="eventOptions" :aria-label="t('planning.form.event')" />
    </FormField>
</template>

<style scoped>
.target-picker { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
