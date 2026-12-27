<script setup lang="ts">
import { isWhole } from '../../../domain/choices.ts';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import ReadyMarginField from '../planning/ReadyMarginField.vue';
import StepListEditor from '../planning/StepListEditor.vue';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { intlLocale } from '../../../i18n/locale.ts';
import type { PlanningSettings } from '../../../domain/planning.ts';

const props = defineProps<{
    settings: PlanningSettings;
    submit: (settings: PlanningSettings) => Promise<unknown>;
}>();
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();

const steps = ref(props.settings.steps.map((step) => ({ ...step })));
const readyDaysBefore = ref<number | null | undefined>(props.settings.readyDaysBefore);
const restDay = ref<string | number>(props.settings.restDay ?? '');
const commissionMargin = ref<number | undefined>(props.settings.commissionMargin);
const weekday = new Intl.DateTimeFormat(intlLocale(), { weekday: 'long', timeZone: 'UTC' });
const restDays = computed(() => [
    { value: '', label: t('settings.planning.noRestDay') },
    ...[1, 2, 3, 4, 5, 6, 7].map((day) => ({ value: day, label: weekday.format(Date.UTC(2026, 0, 4 + day)) })),
]);
const { saving, errors, saved, run } = useFormSubmit();
const dirty = ref(false);
const { settle } = useFormDirty(dirty, () => [steps.value, readyDaysBefore.value, restDay.value, commissionMargin.value]);

const onSubmit = () => run(async () => {
    const margin = readyDaysBefore.value;
    const commission = commissionMargin.value;
    if (!isWhole(margin)) {
        throw new Error(t('settings.planning.marginRequired'));
    }
    if (!isWhole(commission)) {
        throw new Error(t('settings.planning.commissionMarginRequired'));
    }
    await props.submit({ commissionMargin: commission, steps: steps.value, readyDaysBefore: margin, restDay: restDay.value === '' ? null : Number(restDay.value) });
    settle();
    emit('saved');
});
</script>

<template>
    <form class="planning-settings-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <div class="planning-settings-form__head">
                <div class="planning-settings-form__intro">
                    <p>{{ t('settings.planning.intro') }}</p>
                    <p>{{ t('settings.planning.marginHint') }}</p>
                </div>
                <div class="planning-settings-form__margin">
                    <FormField as="group" :label="t('settings.planning.margin')" :error="errors['readyDaysBefore']">
                        <ReadyMarginField v-model="readyDaysBefore" />
                    </FormField>
                    <BaseButton type="submit" :loading="saving" :saved="saved">{{ t('settings.planning.save') }}</BaseButton>
                </div>
            </div>
            <FormSection>
                <FormField :label="t('settings.planning.restDay')" :hint="t('settings.planning.restDayHint')">
                    <BaseSelect v-model="restDay" :options="restDays" class="planning-settings-form__rest-day" />
                </FormField>
                <FormField as="group" :label="t('settings.planning.commissionMargin')" :hint="t('settings.planning.commissionMarginHint')">
                    <BaseNumberField v-model="commissionMargin" :min="0" :label="t('settings.planning.commissionMargin')" class="planning-settings-form__rest-day" />
                </FormField>
            </FormSection>
            <FormSection :title="t('settings.planning.steps')" :description="t('settings.planning.stepsHint')">
                <StepListEditor v-model="steps" />
            </FormSection>
        </fieldset>
    </form>
</template>

<style scoped>
.planning-settings-form { display: flex; flex-direction: column; gap: var(--space-4); }
.planning-settings-form__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-4); }
.planning-settings-form__intro { display: flex; flex: 1 1 16rem; flex-direction: column; gap: var(--space-2); color: var(--color-muted); font-size: var(--font-size-md); }
.planning-settings-form__intro p { margin: 0; }
.planning-settings-form__margin { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: flex-end; gap: var(--space-3) var(--space-4); max-width: 100%; }
.planning-settings-form__rest-day { max-width: 16rem; }
</style>
