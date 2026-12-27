<script setup lang="ts">
import { textOr } from '../../../domain/choices.ts';
import { computed, reactive } from 'vue';
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { ChannelPayload } from '../../../domain/channelPayload.ts';
import type { Service } from '../../../domain/service.ts';

const props = withDefaults(defineProps<{
    channel?: SalesChannel | null | undefined;
    services: Pick<Service, 'key' | 'label'>[];
    submit: (payload: ChannelPayload) => Promise<unknown>;
}>(), { channel: null });
const emit = defineEmits<{ saved: [name: string]; cancel: [] }>();
const { t } = useI18n();

const NONE = '__none__';
const KINDS = ['market', 'online', 'direct'];
const form = reactive({ name: props.channel?.name ?? '', kind: props.channel?.kind ?? 'online', service: props.channel?.service ?? NONE });
const { saving, errors, run } = useFormSubmit();

const serviceOptions = computed(() => [
    { value: NONE, label: t('common.none') },
    ...props.services.map((service) => ({ value: service.key, label: service.label })),
]);

async function onSubmit() {
    await run(async () => {
        await props.submit({ name: form.name, kind: form.kind, service: form.service === NONE ? null : form.service });
        emit('saved', form.name.trim());
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="sales-channel-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <FormField :label="t('channels.name')" :error="errors['name']">
                    <input v-model="form.name" type="text" required maxlength="100" :placeholder="t('channels.namePlaceholder')">
                </FormField>
                <FormField as="group" :label="t('channels.kind')" :error="errors['kind']" :aside="channel?.main ? t('channels.mainKindHint') : t(`channels.kindHints.${form.kind}`)">
                    <RadioGroupRoot :model-value="form.kind" @update:model-value="form.kind = textOr($event, form.kind)" class="segmented" :aria-label="t('channels.kind')" :disabled="channel?.main === true">
                        <RadioGroupItem v-for="option in KINDS" :key="option" :value="option" class="segmented__item">{{ t(`channels.kinds.${option}`) }}</RadioGroupItem>
                    </RadioGroupRoot>
                </FormField>
                <FormField as="group" :label="t('channels.service')" :error="errors['service']" :hint="t('channels.serviceHint')">
                    <BaseSelect v-model="form.service" :options="serviceOptions" :aria-label="t('channels.service')" />
                </FormField>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t(channel ? 'channels.save' : 'channels.create') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.sales-channel-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
