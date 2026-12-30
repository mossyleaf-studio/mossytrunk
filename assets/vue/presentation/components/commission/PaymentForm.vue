<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import { localDay } from '../../../domain/days.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';

const { t } = useI18n();

const props = defineProps<{ submit: (paidOn: string) => Promise<unknown> }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();

const form = reactive({ paidOn: localDay() });
const { saving, errors, run } = useFormSubmit('paidOn');
useFormDirty(ref(false), () => form);

async function onSubmit() {
    await run(async () => {
        await props.submit(form.paidOn);
        emit('saved');
    });
}
</script>

<template>
    <form class="payment-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormField as="group" :label="t('commissions.payment.day')" :error="errors['paidOn']">
                <BaseDatePicker :disabled="saving" required v-model="form.paidOn" />
            </FormField>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('commissions.payment.mark') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>
