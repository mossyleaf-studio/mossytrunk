<script setup>
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormError from '../ui/FormError.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import FormSection from '../ui/FormSection.vue';
import StepListEditor from './StepListEditor.vue';
import TargetPicker from './TargetPicker.vue';
import { useFormSubmit } from '../../../composables/useFormSubmit.ts';
import { usePlanning, useTarget } from '../../../composables/usePlanning.ts';
import { usePlanningSettings } from '../../../composables/usePlanningSettings.ts';
import { useFormDirty } from '../../../composables/useFormDirty.ts';

const props = defineProps({
    owner: { type: Object, required: true },
    release: { type: Object, default: null },
});
const emit = defineEmits(['saved', 'cancel']);
const { t } = useI18n();

const { plan, replan } = usePlanning();
const { loadError: settingsError, load: loadSettings } = usePlanningSettings();
const { saving, errors, run } = useFormSubmit('form', { byField: false });

const { moment, day, eventId, payload: target } = useTarget(props.release);
const steps = ref(props.release?.steps.map(({ label, days, perDesign, waiting, done }) => ({ label, days, perDesign, waiting, done })) ?? []);

async function loadDefaultSteps() {
    const settings = await loadSettings();
    if (settings) steps.value = settings.steps.map((step) => ({ ...step }));
    settle();
}

onMounted(() => (props.release ? settle() : loadDefaultSteps()));

const onSubmit = () => run(async () => {
    const payload = { ...target(), steps: steps.value };
    await (props.release ? replan(props.release.id, payload) : plan(props.owner, payload));
    emit('saved');
});

const dirty = defineModel('dirty', { type: Boolean, default: false });
const { settle } = useFormDirty(dirty, () => [moment.value, day.value, eventId.value, steps.value]);
</script>

<template>
    <form class="release-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormError v-if="errors.form">{{ errors.form }}</FormError>
            <LoadFailure v-if="settingsError" :error="settingsError" @retry="loadDefaultSteps" />
            <FormSection>
                <TargetPicker v-model:moment="moment" v-model:day="day" v-model:event-id="eventId" :event="release?.event" :label="t('planning.form.moment')" :day-label="t('planning.form.day')" />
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
