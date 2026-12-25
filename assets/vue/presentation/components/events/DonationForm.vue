<script setup lang="ts">
import { toCents } from '../../../domain/cents.ts';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { DonationPayload } from '../../../domain/event.ts';

const props = defineProps<{
    submit: (payload: DonationPayload) => Promise<unknown>;
}>();
const emit = defineEmits<{ saved: [amount: Cents]; cancel: [] }>();
const { t } = useI18n();

const blank = (): { label: string; amount: Cents | null } => ({ label: '', amount: null });
const form = reactive(blank());
const { saving, errors, run } = useFormSubmit('amount');

async function onSubmit() {
    await run(async () => {
        await props.submit({ label: form.label || null, amount: form.amount ?? toCents(0) });
        emit('saved', form.amount ?? toCents(0));
        Object.assign(form, blank());
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="donation-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <FormRow tracks="1 2">
                    <FormField :label="t('events.donationForm.amount')" :error="errors['amount']">
                        <BaseMoneyField v-model="form.amount" />
                    </FormField>
                    <FormField optional :label="t('events.donationForm.label')" :error="errors['label']">
                        <input v-model="form.label" type="text" :placeholder="t('events.donationForm.labelPlaceholder')">
                    </FormField>
                </FormRow>
            </FormSection>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('events.donationForm.add') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.donation-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
