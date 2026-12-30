<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import CommissionLines from './CommissionLines.vue';
import CustomerSelect from './CustomerSelect.vue';
import { localDay } from '../../../domain/days.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import type { Commission, CommissionPayload, DraftLine } from '../../../domain/commission.ts';
import type { Customer, CustomerPayload } from '../../../domain/customer.ts';

const { t } = useI18n();

const props = defineProps<{
    commission?: Commission;
    customers: Customer[];
    saveCustomer: (payload: CustomerPayload) => Promise<{ id: string }>;
    submit: (payload: CommissionPayload) => Promise<unknown>;
}>();
const emit = defineEmits<{ saved: [title: string]; cancel: [] }>();

const firstLines: DraftLine[] = props.commission?.lines.map(({ name, details, quantity, unitPrice }) => ({ name, details: details ?? '', quantity, unitPrice })) ?? [{ name: '', details: '', quantity: 1, unitPrice: null }];
const form = reactive({
    customerId: props.commission?.customer.id ?? '',
    title: props.commission?.title ?? '',
    date: props.commission?.date ?? localDay(),
    note: props.commission?.note ?? '',
    lines: firstLines,
});
const { saving, errors, run } = useFormSubmit();
useFormDirty(ref(false), () => form);

function payload(): CommissionPayload {
    return {
        customerId: form.customerId,
        title: form.title,
        date: form.date,
        note: form.note,
        lines: form.lines.map(({ name, details, quantity, unitPrice }) => ({ name, details, quantity: quantity ?? 0, unitPrice })),
    };
}

async function onSubmit() {
    await run(async () => {
        await props.submit(payload());
        emit('saved', form.title.trim());
    });
}
</script>

<template>
    <form class="commission-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <FormField as="group" :label="t('commissions.form.customer')" :error="errors['customerId']">
                    <CustomerSelect v-model="form.customerId" :customers="customers" :save="saveCustomer" />
                </FormField>
                <FormRow tracks="2 1">
                    <FormField :label="t('commissions.form.title')" :error="errors['title']">
                        <input v-model="form.title" type="text" maxlength="255">
                    </FormField>
                    <FormField as="group" :label="t('commissions.form.date')" :error="errors['date']">
                        <BaseDatePicker :disabled="saving" required v-model="form.date" />
                    </FormField>
                </FormRow>
                <FormField :label="t('commissions.form.note')" :error="errors['note']" optional>
                    <textarea v-model="form.note" rows="2" maxlength="2000" />
                </FormField>
            </FormSection>
            <FormSection :title="t('commissions.lines.title')">
                <CommissionLines v-model="form.lines" :errors="errors" />
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ commission ? t('commissions.form.save') : t('commissions.form.create') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.commission-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
