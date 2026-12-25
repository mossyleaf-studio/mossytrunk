<script setup lang="ts">
import { computed, reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDateRangePicker from '../ui/BaseDateRangePicker.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import ReadyMarginField from '../planning/ReadyMarginField.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { EventDetail, EventPayload } from '../../../domain/event.ts';

const props = withDefaults(defineProps<{
    event?: EventDetail | null | undefined;
    submit: (payload: EventPayload) => Promise<unknown>;
    workspaceMargin?: number | null | undefined;
    settingsError?: Error | null | undefined;
}>(), { event: null, workspaceMargin: null, settingsError: null });
const emit = defineEmits<{ saved: [name: string]; cancel: []; 'retry-settings': [] }>();
const { t } = useI18n();

const emptyForm = (): EventPayload => ({ name: '', location: '', startDate: '', endDate: '', readyDaysBefore: null });
const fromEvent = (event: EventDetail): EventPayload => ({ name: event.name, location: event.location, startDate: event.startDate, endDate: event.endDate, readyDaysBefore: event.readyDaysBefore ?? null });
const form = reactive(props.event ? fromEvent(props.event) : emptyForm());
const { saving, errors, run } = useFormSubmit();
const isEditing = computed(() => props.event !== null);
const datesError = computed(() => [...new Set([errors.value['startDate'], errors.value['endDate']])].filter(Boolean).join(' ') || undefined);
async function onSubmit() {
    await run(async () => {
        await props.submit({ ...form, readyDaysBefore: form.readyDaysBefore ?? null });
        emit('saved', form.name);
        if (!isEditing.value) {
            Object.assign(form, emptyForm());
        }
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="event-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <LoadFailure v-if="settingsError" :error="settingsError" @retry="emit('retry-settings')" />

            <FormSection>
                <FormRow>
                    <FormField :label="t('events.form.name')" :error="errors['name']">
                        <input v-model="form.name" type="text" required :placeholder="t('events.form.namePlaceholder')">
                    </FormField>
                    <FormField :label="t('events.form.location')" :error="errors['location']">
                        <input v-model="form.location" type="text" required :placeholder="t('events.form.locationPlaceholder')">
                    </FormField>
                </FormRow>
                <FormField as="group" :label="t('events.form.dates')" :error="datesError">
                    <BaseDateRangePicker v-model:start="form.startDate" v-model:end="form.endDate" :invalid="Boolean(datesError)" />
                </FormField>
                <FormField
                    as="group"
                    :label="t('events.form.readiness')"
                    :error="errors['readyDaysBefore']"
                    :aside="workspaceMargin === null ? undefined : t('events.form.readinessDefault', workspaceMargin)"
                    optional
                >
                    <ReadyMarginField v-model="form.readyDaysBefore" :placeholder="workspaceMargin" />
                </FormField>
            </FormSection>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ isEditing ? t('events.form.save') : t('events.form.create') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.event-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
