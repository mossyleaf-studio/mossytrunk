<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import FormError from './FormError.vue';

const props = defineProps({
    errors: { type: Object, required: true },
    submits: { type: Number, default: null },
});
const { t } = useI18n();
const root = ref(null);

const fieldCount = computed(() => Object.keys(props.errors).filter((key) => key !== 'form').length);

function focusFirstInvalid() {
    const invalid = root.value?.closest('form')?.querySelector('.form-field--invalid');
    const control = invalid?.querySelector('.form-field__control :is(input, textarea, button, [role="combobox"]):not(:disabled)');
    control?.focus();
    return control !== undefined && control !== null;
}

watch(() => props.submits ?? Object.keys(props.errors).join('|'), async () => {
    if (fieldCount.value === 0) return;
    await nextTick();
    if (!focusFirstInvalid()) requestAnimationFrame(focusFirstInvalid);
}, { flush: 'post' });

watch(() => props.errors.form, async (message) => {
    if (!message) return;
    await nextTick();
    root.value?.firstElementChild?.scrollIntoView({ block: 'nearest' });
}, { flush: 'post' });
</script>

<template>
    <div ref="root" class="form-errors">
        <FormError v-if="errors.form">{{ errors.form }}</FormError>
        <FormError v-else-if="fieldCount > 0">{{ t('ui.form.errorSummary', { count: fieldCount }, fieldCount) }}</FormError>
    </div>
</template>

<style scoped>
.form-errors { display: contents; }
</style>
