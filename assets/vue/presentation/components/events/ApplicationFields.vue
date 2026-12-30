<script setup lang="ts">
import { RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { oneOf } from '../../../domain/choices.ts';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import FormField from '../ui/FormField.vue';
import RadioCard from '../ui/RadioCard.vue';
import { APPLICATION_CLOSINGS, type ApplicationClosing } from '../../../domain/eventApplication.ts';

defineProps<{ errors: Record<string, string | undefined>; disabled: boolean }>();
const opensOn = defineModel<string>('opensOn', { required: true });
const closing = defineModel<ApplicationClosing>('closing', { required: true });
const closesOn = defineModel<string>('closesOn', { required: true });
const link = defineModel<string>('link', { required: true });
const { t } = useI18n();
</script>

<template>
    <FormField as="group" :label="t('events.form.opensOn')" :error="errors['opensOn']" :hint="t('events.form.opensOnHint')" optional>
        <BaseDatePicker :disabled="disabled" v-model="opensOn" />
    </FormField>
    <FormField as="group" :label="t('events.form.closing')" :error="errors['closing']">
        <RadioGroupRoot :model-value="closing" @update:model-value="closing = oneOf(APPLICATION_CLOSINGS, $event, closing)" class="application-fields__closings" :aria-label="t('events.form.closing')">
            <RadioCard value="day">{{ t('events.form.closings.day') }}</RadioCard>
            <Transition name="reveal">
                <div v-if="closing === 'day'" class="reveal">
                    <div>
                        <FormField as="group" hide-label :label="t('events.form.closesOn')" :error="errors['closesOn']">
                            <BaseDatePicker :disabled="disabled" v-model="closesOn" />
                        </FormField>
                    </div>
                </div>
            </Transition>
            <RadioCard value="until_event">{{ t('events.form.closings.until_event') }}</RadioCard>
            <RadioCard value="not_announced" :description="t('events.form.notAnnouncedHint')">{{ t('events.form.closings.not_announced') }}</RadioCard>
        </RadioGroupRoot>
    </FormField>
    <FormField :label="t('events.form.link')" :error="errors['applicationLink']" optional>
        <input v-model="link" type="url" placeholder="https://">
    </FormField>
</template>

<style scoped>
.application-fields__closings { display: flex; flex-direction: column; gap: var(--space-2); }
</style>
