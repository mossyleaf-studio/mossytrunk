<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDateRangePicker from '../ui/BaseDateRangePicker.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import type { EventDays } from '../../../domain/event.ts';

const props = defineProps<{ submit: (days: EventDays) => Promise<unknown> }>();
const emit = defineEmits<{ cancel: [] }>();
const { t } = useI18n();
const startDate = ref('');
const endDate = ref('');
const { saving, errors, run } = useFormSubmit();
useFormDirty(ref(false), () => [startDate.value, endDate.value]);
const datesError = computed(() => [...new Set([errors.value['startDate'], errors.value['endDate']])].filter(Boolean).join(' ') || undefined);
const root = useTemplateRef('root');
const onSubmit = () => run(() => props.submit({ startDate: startDate.value, endDate: endDate.value }));

onMounted(() => root.value?.querySelector<HTMLElement>('[role="spinbutton"]')?.focus());
</script>

<template>
    <form ref="root" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock exact-days-form" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormField as="group" :label="t('events.form.dates')" :error="datesError">
                <BaseDateRangePicker v-model:start="startDate" v-model:end="endDate" :invalid="Boolean(datesError)" />
            </FormField>
            <FormActions>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" variant="secondary" :loading="saving">{{ t('events.detail.confirm') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.exact-days-form { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
