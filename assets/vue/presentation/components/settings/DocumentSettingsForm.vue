<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import type { DocumentSettings, DocumentSettingsPayload } from '../../../domain/documentSettings.ts';

const props = defineProps<{ settings: DocumentSettings; submit: (payload: DocumentSettingsPayload) => Promise<unknown> }>();
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();

const form = reactive({
    sellerName: props.settings.sellerName,
    sellerAddress: props.settings.sellerAddress,
    sellerSiret: props.settings.sellerSiret,
    vatMention: props.settings.vatMention,
    paymentTerms: props.settings.paymentTerms,
    paymentDays: String(props.settings.paymentDays),
    latePenaltyRate: props.settings.latePenaltyRate,
    firstInvoiceNumber: String(props.settings.firstInvoiceNumber),
});
const { saving, errors, saved, run } = useFormSubmit('form');
const dirty = ref(false);
const { settle } = useFormDirty(dirty, () => form);

const whole = (field: 'paymentDays' | 'firstInvoiceNumber') => {
    const value = form[field].trim();
    if (/^[0-9]+$/.test(value)) return Number(value);
    const message = t('settings.documents.wholeNumber');
    throw Object.assign(new Error(message), { fieldErrors: { [field]: message } });
};

const onSubmit = () => run(async () => {
    await props.submit({ ...form, paymentDays: whole('paymentDays'), firstInvoiceNumber: whole('firstInvoiceNumber') });
    settle();
    emit('saved');
});
</script>

<template>
    <form class="document-settings-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormSection :title="t('settings.documents.seller')">
                <FormField :label="t('settings.documents.sellerName')" :hint="t('settings.documents.sellerNameHint')" :error="errors['sellerName']">
                    <input v-model="form.sellerName" type="text" maxlength="255">
                </FormField>
                <FormField :label="t('settings.documents.sellerAddress')" :error="errors['sellerAddress']">
                    <textarea v-model="form.sellerAddress" rows="3" maxlength="1000" />
                </FormField>
                <FormField :label="t('settings.documents.sellerSiret')" :error="errors['sellerSiret']">
                    <input v-model="form.sellerSiret" type="text" inputmode="numeric" maxlength="20">
                </FormField>
                <FormField :label="t('settings.documents.vatMention')" :hint="t('settings.documents.vatMentionHint')" :error="errors['vatMention']">
                    <textarea v-model="form.vatMention" rows="2" maxlength="1000" />
                </FormField>
            </FormSection>
            <FormSection :title="t('settings.documents.payment')">
                <FormField :label="t('settings.documents.paymentTerms')" :hint="t('settings.documents.paymentTermsHint')" :error="errors['paymentTerms']">
                    <textarea v-model="form.paymentTerms" rows="2" maxlength="1000" />
                </FormField>
                <FormRow>
                    <FormField :label="t('settings.documents.paymentDays')" :error="errors['paymentDays']">
                        <input v-model="form.paymentDays" type="text" inputmode="numeric" maxlength="3">
                    </FormField>
                    <FormField :label="t('settings.documents.latePenaltyRate')" :hint="t('settings.documents.latePenaltyRateHint')" :error="errors['latePenaltyRate']">
                        <input v-model="form.latePenaltyRate" type="text" maxlength="255">
                    </FormField>
                </FormRow>
                <FormField :label="t('settings.documents.firstInvoiceNumber')" :hint="t(settings.invoiceIssued ? 'settings.documents.firstInvoiceNumberLocked' : 'settings.documents.firstInvoiceNumberHint')" :error="errors['firstInvoiceNumber']">
                    <input v-model="form.firstInvoiceNumber" type="text" inputmode="numeric" maxlength="9" :readonly="settings.invoiceIssued">
                </FormField>
            </FormSection>
            <FormErrors :errors="errors" />
            <FormActions>
                <BaseButton type="submit" :loading="saving" :saved="saved">{{ t('settings.documents.save') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.document-settings-form { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
