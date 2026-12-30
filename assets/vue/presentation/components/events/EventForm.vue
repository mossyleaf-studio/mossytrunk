<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDateRangePicker from '../ui/BaseDateRangePicker.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import RadioCard from '../ui/RadioCard.vue';
import ApplicationFields from './ApplicationFields.vue';
import MonthFields from './MonthFields.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import ReadyMarginField from '../planning/ReadyMarginField.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { oneOf } from '../../../domain/choices.ts';
import { type EventDetail, type EventPayload } from '../../../domain/event.ts';
import { EVENT_STATUSES, monthDates, type EventStatus } from '../../../domain/eventApplication.ts';

const props = withDefaults(defineProps<{
    event?: EventDetail | null | undefined;
    submit: (payload: EventPayload) => Promise<unknown>;
    workspaceMargin?: number | null | undefined;
    settingsError?: Error | null | undefined;
}>(), { event: null, workspaceMargin: null, settingsError: null });
const emit = defineEmits<{ saved: [name: string]; cancel: []; 'retry-settings': [] }>();
const { t } = useI18n();

const emptyForm = () => ({
    name: '', location: '', startDate: '', endDate: '', readyDaysBefore: null as number | null | undefined,
    status: 'confirmed' as EventPayload['status'], opensOn: '', closing: 'not_announced' as EventPayload['closing'], closesOn: '', applicationLink: '',
    priority: 0 as number | null | undefined, attendance: null as number | null | undefined, notes: '',
});
const fromEvent = (event: EventDetail) => ({
    name: event.name,
    location: event.location,
    startDate: event.approximate ? '' : event.startDate,
    endDate: event.approximate ? '' : event.endDate,
    readyDaysBefore: event.readyDaysBefore ?? null,
    status: event.status,
    opensOn: event.opensOn ?? '',
    closing: event.closing,
    closesOn: event.closesOn ?? '',
    applicationLink: event.applicationLink ?? '',
    priority: event.priority,
    attendance: event.attendance,
    notes: event.notes ?? '',
});
const form = reactive(props.event ? fromEvent(props.event) : emptyForm());
const period = reactive({ precision: props.event?.approximate ? 'month' : 'days', month: props.event?.approximate ? props.event.startDate.slice(0, 7) : '' });
const unconfirmed = computed(() => form.status !== 'confirmed');
const approximate = computed(() => period.precision === 'month');
const needsDays = computed(() => !unconfirmed.value && approximate.value);
const PARTICIPATIONS = ['unconfirmed', 'confirmed'] as const;
const PRECISIONS = ['days', 'month'] as const;
let lastUnconfirmed: EventStatus = 'to_apply';
watch(() => form.status, (status) => { if (status !== 'confirmed') lastUnconfirmed = status; }, { immediate: true });
const participation = computed({
    get: () => (unconfirmed.value ? 'unconfirmed' : 'confirmed'),
    set: (value) => { form.status = value === 'confirmed' ? 'confirmed' : lastUnconfirmed; },
});
const statusOptions = () => EVENT_STATUSES.filter((value) => value !== 'confirmed').map((value) => ({ value, label: t(`events.status.${value}`) }));
const payload = (): EventPayload => ({
    ...form,
    ...(approximate.value ? monthDates(period.month) : {}),
    approximate: approximate.value,
    readyDaysBefore: form.readyDaysBefore ?? null,
    opensOn: form.opensOn || null,
    closesOn: form.closing === 'day' ? form.closesOn || null : null,
    applicationLink: form.applicationLink.trim() || null,
    priority: form.priority ?? null,
    attendance: form.attendance ?? null,
    notes: form.notes.trim() ? form.notes : null,
});
const { saving, errors, run } = useFormSubmit();
const isEditing = computed(() => props.event !== null);
const datesError = computed(() => (needsDays.value
    ? t('events.form.needsDays')
    : [...new Set([errors.value['startDate'], errors.value['endDate']])].filter(Boolean).join(' ') || undefined));
watch(needsDays, (needed) => { if (!needed && errors.value['startDate'] === t('events.form.needsDays')) errors.value = {}; });
const APPLICATION_FIELDS = ['opensOn', 'closing', 'closesOn', 'applicationLink'];
const showApplication = computed(() => unconfirmed.value || APPLICATION_FIELDS.some((name) => errors.value[name]));
async function onSubmit() {
    await run(async () => {
        if (needsDays.value) throw Object.assign(new Error(t('events.form.needsDays')), { fieldErrors: { startDate: t('events.form.needsDays') } });
        await props.submit(payload());
        emit('saved', form.name);
        if (!isEditing.value) {
            Object.assign(form, emptyForm());
            Object.assign(period, { precision: 'days', month: '' });
        }
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => ({ ...form, ...period }));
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
                <FormField as="group" :label="t('events.form.participation')" :error="isEditing && unconfirmed ? undefined : errors['status']">
                    <RadioGroupRoot :model-value="participation" @update:model-value="participation = oneOf(PARTICIPATIONS, $event, participation)" class="event-form__cards" :aria-label="t('events.form.participation')">
                        <RadioCard value="unconfirmed" :description="t('events.form.unconfirmedHint')">{{ t('events.form.unconfirmed') }}</RadioCard>
                        <RadioCard value="confirmed" :description="t('events.form.confirmedHint')">{{ t('events.form.confirmed') }}</RadioCard>
                    </RadioGroupRoot>
                </FormField>
                <Transition name="reveal">
                    <div v-if="isEditing && unconfirmed" class="reveal">
                        <div>
                            <FormField as="group" :label="t('events.form.status')" :error="errors['status']">
                                <BaseSelect v-model="form.status" :options="statusOptions()" :aria-label="t('events.form.status')" />
                            </FormField>
                        </div>
                    </div>
                </Transition>
                <FormField as="group" :label="t('events.form.dates')" :error="datesError">
                    <RadioGroupRoot :model-value="period.precision" @update:model-value="period.precision = oneOf(PRECISIONS, $event, 'days')" class="event-form__cards" :aria-label="t('events.form.dates')">
                        <RadioCard value="days">{{ t('events.form.preciseDays') }}</RadioCard>
                        <RadioCard value="month">{{ t('events.form.monthOnly') }}</RadioCard>
                    </RadioGroupRoot>
                    <Transition name="reveal">
                        <div v-if="approximate" class="reveal"><div><MonthFields v-model="period.month" /></div></div>
                    </Transition>
                    <Transition name="reveal">
                        <div v-if="!approximate" class="reveal"><div><BaseDateRangePicker :disabled="saving" v-model:start="form.startDate" v-model:end="form.endDate" :invalid="Boolean(datesError)" /></div></div>
                    </Transition>
                </FormField>
            </FormSection>
            <Transition name="reveal">
                <div v-if="showApplication" class="reveal">
                    <div>
                        <FormSection :title="t('events.form.application')" class="event-form__section">
                            <ApplicationFields
                                :disabled="saving"
                                v-model:opens-on="form.opensOn"
                                v-model:closing="form.closing"
                                v-model:closes-on="form.closesOn"
                                v-model:link="form.applicationLink"
                                :errors="errors"
                            />
                        </FormSection>
                    </div>
                </div>
            </Transition>
            <FormSection class="event-form__section">
                <FormRow>
                    <FormField as="group" :label="t('events.form.priority')" :error="errors['priority']">
                        <BaseNumberField v-model="form.priority" exact :min="0" :label="t('events.form.priority')" />
                    </FormField>
                    <FormField as="group" :label="t('events.form.attendance')" :error="errors['attendance']" optional>
                        <BaseNumberField v-model="form.attendance" exact :min="0" :label="t('events.form.attendance')" />
                    </FormField>
                </FormRow>
                <FormField :label="t('events.form.notes')" :error="errors['notes']" optional>
                    <textarea v-model="form.notes" rows="4" />
                </FormField>
                <FormField as="group" :label="t('events.form.readiness')" :error="errors['readyDaysBefore']" optional>
                    <ReadyMarginField v-model="form.readyDaysBefore" :placeholder="workspaceMargin" brief />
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
.event-form__cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: var(--space-2); }
.event-form__section { padding-top: var(--space-5); border-top: 0.0625rem solid var(--color-border); }
</style>
