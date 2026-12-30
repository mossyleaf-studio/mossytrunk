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

const props = defineProps<{ label: string; action: string; message?: string | undefined; day?: string | undefined; submit: (issuedOn: string) => Promise<unknown> }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();

const form = reactive({ issuedOn: props.day ?? localDay() });
const { saving, errors, run } = useFormSubmit();
useFormDirty(ref(false), () => form);

async function onSubmit() {
    await run(async () => {
        await props.submit(form.issuedOn);
        emit('saved');
    });
}
</script>

<template>
    <form class="document-date-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <p v-if="message" class="document-date-form__message">{{ message }}</p>
            <FormField as="group" :label="label" :error="errors['issuedOn']">
                <BaseDatePicker :disabled="saving" required v-model="form.issuedOn" />
            </FormField>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ action }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.document-date-form { display: flex; flex-direction: column; gap: var(--space-5); }
.document-date-form__message { margin: 0; }
</style>
