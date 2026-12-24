<script setup lang="ts">
import { reactive, ref } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import { useFormDirty } from '../../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../../composables/useFormSubmit.ts';
import type { Customer, CustomerKind, CustomerPayload } from '../../../domain/customer.ts';

const { t } = useI18n();

const props = defineProps<{ customer?: Customer; submit: (payload: CustomerPayload) => Promise<unknown> }>();
const emit = defineEmits<{ saved: [name: string]; cancel: [] }>();

const kinds: CustomerKind[] = ['private', 'business'];
const form = reactive({
    kind: props.customer?.kind ?? 'private',
    name: props.customer?.name ?? '',
    email: props.customer?.contact.email ?? '',
    phone: props.customer?.contact.phone ?? '',
    street: props.customer?.address.street ?? '',
    postcode: props.customer?.address.postcode ?? '',
    city: props.customer?.address.city ?? '',
    country: props.customer?.address.country ?? '',
    contactName: props.customer?.business.contactName ?? '',
    siret: props.customer?.business.siret ?? '',
    vatNumber: props.customer?.business.vatNumber ?? '',
});
const { saving, errors, run } = useFormSubmit('name');
useFormDirty(ref(false), () => form);

function payload(): CustomerPayload {
    const business = form.kind === 'business';
    return {
        kind: form.kind,
        name: form.name,
        contact: { email: form.email.trim(), phone: form.phone },
        address: { street: form.street, postcode: form.postcode, city: form.city, country: form.country },
        business: {
            contactName: business ? form.contactName : null,
            siret: business ? form.siret : null,
            vatNumber: business ? form.vatNumber : null,
        },
    };
}

async function onSubmit() {
    await run(async () => {
        await props.submit(payload());
        emit('saved', form.name.trim());
    });
}
</script>

<template>
    <form class="customer-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <FormField as="group" :label="t('commissions.kind')" :error="errors.kind">
                    <ChoiceGroup v-model="form.kind" class="customer-form__kinds" :aria-label="t('commissions.kind')">
                        <ToggleGroupItem v-for="kind in kinds" :key="kind" :value="kind" class="chip">{{ t(`commissions.kinds.${kind}`) }}</ToggleGroupItem>
                    </ChoiceGroup>
                </FormField>
                <FormField :label="t(`commissions.names.${form.kind}`)" :error="errors.name">
                    <input v-model="form.name" type="text" maxlength="255">
                </FormField>
                <FormField v-if="form.kind === 'business'" :label="t('commissions.contactName')" :error="errors['business.contactName']" optional>
                    <input v-model="form.contactName" type="text" maxlength="255">
                </FormField>
                <FormRow>
                    <FormField :label="t('commissions.email')" :error="errors['contact.email']" optional>
                        <input v-model="form.email" type="email" maxlength="255">
                    </FormField>
                    <FormField :label="t('commissions.phone')" :error="errors['contact.phone']" optional>
                        <input v-model="form.phone" type="tel" maxlength="50">
                    </FormField>
                </FormRow>
                <FormRow v-if="form.kind === 'business'">
                    <FormField :label="t('commissions.siret')" :error="errors['business.siret']" :hint="t('commissions.siretHint')" optional>
                        <input v-model="form.siret" type="text" inputmode="numeric">
                    </FormField>
                    <FormField :label="t('commissions.vatNumber')" :error="errors['business.vatNumber']" optional>
                        <input v-model="form.vatNumber" type="text" maxlength="20">
                    </FormField>
                </FormRow>
            </FormSection>
            <FormSection :title="t('commissions.billingAddress')">
                <FormField :label="t('commissions.street')" :error="errors['address.street']" optional>
                    <input v-model="form.street" type="text" maxlength="255">
                </FormField>
                <FormRow tracks="1 2">
                    <FormField :label="t('commissions.postcode')" :error="errors['address.postcode']" optional>
                        <input v-model="form.postcode" type="text" maxlength="20">
                    </FormField>
                    <FormField :label="t('commissions.city')" :error="errors['address.city']" optional>
                        <input v-model="form.city" type="text" maxlength="255">
                    </FormField>
                </FormRow>
                <FormField :label="t('commissions.country')" :error="errors['address.country']" optional>
                    <input v-model="form.country" type="text" maxlength="255">
                </FormField>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ customer ? t('commissions.save') : t('commissions.create') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.customer-form { display: flex; flex-direction: column; gap: var(--space-5); }
.customer-form__kinds { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
