<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { NotePayload } from '../../../domain/orderPayload.ts';

const props = withDefaults(defineProps<{ note?: string | null | undefined; submit: (payload: NotePayload) => Promise<unknown> }>(), { note: null });
const emit = defineEmits<{ saved: []; cancel: [] }>();
const { t } = useI18n();

const text = ref(props.note ?? '');
const { saving, errors, run } = useFormSubmit();

async function onSubmit() {
    await run(async () => {
        await props.submit({ note: text.value });
        emit('saved');
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => text.value);
</script>

<template>
    <form class="note-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection>
                <FormField :label="t('orders.form.note')" :error="errors['note']" optional>
                    <textarea v-model="text" rows="3" :placeholder="t('orders.form.notePlaceholder')" />
                </FormField>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('orders.note.submit') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.note-form { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
