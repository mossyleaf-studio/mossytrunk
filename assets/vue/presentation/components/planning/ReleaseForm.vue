<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import FormSection from '../ui/FormSection.vue';
import StepListEditor from './StepListEditor.vue';
import TargetPicker from './TargetPicker.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { targetOf, targetPayload } from '../../../domain/target.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { PlanningSettings, Release, ReleasePayload } from '../../../domain/planning.ts';
import type { EventSummary } from '../../../domain/event.ts';
import type { UnconfirmedEvent } from '../../../domain/eventApplication.ts';

const props = withDefaults(defineProps<{
    release?: Release | null | undefined;
    settings?: PlanningSettings | null | undefined;
    settingsError?: Error | null | undefined;
    events: EventSummary[];
    unconfirmed?: UnconfirmedEvent[] | undefined;
    eventsLoaded?: boolean | undefined;
    eventsError?: Error | null | undefined;
    submit: (payload: ReleasePayload) => Promise<unknown>;
}>(), { release: null, settings: null, settingsError: null, eventsLoaded: false, eventsError: null, unconfirmed: () => [] });
const emit = defineEmits<{ saved: []; cancel: []; 'retry-settings': []; 'retry-events': [] }>();
const { t } = useI18n();

const { saving, errors, run } = useFormSubmit('form', { byField: false });

const initial = targetOf(props.release);
const moment = ref(initial.moment);
const day = ref(initial.day);
const eventId = ref(initial.eventId);
const steps = ref<ReleasePayload['steps']>(props.release?.steps.map(({ label, days, perDesign, waiting, done }) => ({ label, days, perDesign, waiting, done })) ?? []);

const onSubmit = () => run(async () => {
    await props.submit({ ...targetPayload(moment.value, day.value, eventId.value), steps: steps.value });
    emit('saved');
});

const dirty = defineModel<boolean>('dirty', { default: false });
const { settle } = useFormDirty(dirty, () => [moment.value, day.value, eventId.value, steps.value]);

let filled = JSON.stringify(steps.value);
watch(() => props.settings, (settings) => {
    if (props.release || !settings || JSON.stringify(steps.value) !== filled) return;
    const next = settings.steps.map((step) => ({ ...step }));
    if (JSON.stringify(next) === filled) return;
    const untouched = !dirty.value;
    steps.value = next;
    filled = JSON.stringify(next);
    if (untouched) settle();
}, { immediate: true });
</script>

<template>
    <form class="release-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <LoadFailure v-if="settingsError" :error="settingsError" @retry="emit('retry-settings')" />
            <FormSection>
                <TargetPicker v-model:moment="moment" v-model:day="day" v-model:event-id="eventId" :event="release?.event" :events="events" :unconfirmed="unconfirmed" :events-loaded="eventsLoaded" :load-error="eventsError" :label="t('planning.form.moment')" :day-label="t('planning.form.day')" @retry="emit('retry-events')" />
            </FormSection>
            <FormSection :title="t('planning.form.steps')" :description="t('planning.form.stepsHint')">
                <StepListEditor v-model="steps" />
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ release ? t('planning.form.save') : t('planning.form.plan') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.release-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
