<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import { APPLICATION_CLOSINGS, type ApplicationClosing } from '../../../domain/eventApplication.ts';

defineProps<{ errors: Record<string, string | undefined> }>();
const opensOn = defineModel<string>('opensOn', { required: true });
const closing = defineModel<ApplicationClosing>('closing', { required: true });
const closesOn = defineModel<string>('closesOn', { required: true });
const link = defineModel<string>('link', { required: true });
const { t } = useI18n();
const closingOptions = () => APPLICATION_CLOSINGS.map((value) => ({ value, label: t(`events.form.closings.${value}`) }));
</script>

<template>
    <FormRow>
        <FormField as="group" :label="t('events.form.opensOn')" :error="errors['opensOn']" optional>
            <BaseDatePicker v-model="opensOn" />
        </FormField>
        <FormField as="group" :label="t('events.form.closing')" :error="errors['closing']">
            <BaseSelect v-model="closing" :options="closingOptions()" :aria-label="t('events.form.closing')" />
        </FormField>
    </FormRow>
    <FormField v-if="closing === 'day'" as="group" :label="t('events.form.closesOn')" :error="errors['closesOn']">
        <BaseDatePicker v-model="closesOn" />
    </FormField>
    <FormField :label="t('events.form.link')" :error="errors['applicationLink']" optional>
        <input v-model="link" type="url" placeholder="https://">
    </FormField>
</template>
