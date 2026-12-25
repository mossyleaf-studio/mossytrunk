<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { toCents, type Cents } from '../../../domain/cents.ts';
import type { PostagePayload } from '../../../domain/orderPayload.ts';

const props = defineProps<{ postage: Cents; submit: (payload: PostagePayload) => Promise<unknown> }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();
const { t } = useI18n();

const amount = ref<Cents | null>(props.postage);
const { saving, errors, run } = useFormSubmit();

async function onSubmit() {
    await run(async () => {
        await props.submit({ postage: amount.value ?? toCents(0) });
        emit('saved');
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => amount.value);
</script>

<template>
    <form class="postage-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <FormField :label="t('orders.postage.amount')" :error="errors['postage']" :hint="t('orders.postage.hint')">
                    <BaseMoneyField v-model="amount" class="control--short" />
                </FormField>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('orders.postage.submit') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.postage-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
