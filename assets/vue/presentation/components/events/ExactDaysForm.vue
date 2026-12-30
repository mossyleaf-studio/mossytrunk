<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDateRangePicker from '../ui/BaseDateRangePicker.vue';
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
const root = ref<HTMLElement | null>(null);
const onSubmit = () => run(() => props.submit({ startDate: startDate.value, endDate: endDate.value }));

onMounted(() => root.value?.querySelector<HTMLElement>('[role="spinbutton"]')?.focus());
</script>

<template>
    <form ref="root" class="exact-days-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <div class="exact-days-form__row">
                <FormField as="group" hide-label class="exact-days-form__dates" :label="t('events.form.dates')" :error="datesError">
                    <BaseDateRangePicker :disabled="saving" v-model:start="startDate" v-model:end="endDate" :invalid="Boolean(datesError)" />
                </FormField>
                <div class="exact-days-form__actions">
                    <BaseButton type="submit" :loading="saving">{{ t('events.detail.confirm') }}</BaseButton>
                    <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                </div>
            </div>
        </fieldset>
    </form>
</template>

<style scoped>
.exact-days-form { display: flex; flex-direction: column; gap: var(--space-4); }
.exact-days-form__row { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-3); }
.exact-days-form__dates { width: 18rem; max-width: 100%; }
.exact-days-form__actions { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
