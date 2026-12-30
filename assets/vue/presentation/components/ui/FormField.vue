<script setup lang="ts">
import { useSlots } from 'vue';
import { Label, VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import FieldError from './FieldError.vue';

const props = withDefaults(defineProps<{
    label: string;
    error?: string | undefined;
    hint?: string | undefined;
    optional?: boolean;
    aside?: string | undefined;
    asideBelow?: boolean;
    hideLabel?: boolean;
    as?: string;
}>(), { error: undefined, hint: undefined, aside: undefined, as: 'label' });

const { t } = useI18n();
const id = `form-field-${Math.random().toString(36).slice(2, 9)}`;
const slots = useSlots();
const hintId = `${id}-hint`;
const asideId = `${id}-aside`;
const describedBy = () => [props.aside || slots['aside'] ? asideId : null, !props.error && props.hint ? hintId : null].filter(Boolean).join(' ') || undefined;
</script>

<template>
    <Label v-if="as === 'label'" :class="['form-field', { 'form-field--invalid': error }]">
        <span class="form-field__line">
            <span class="form-field__title"><span class="form-field__label">{{ label }}</span>{{ ' ' }}<span v-if="optional" class="form-field__optional">{{ t('ui.form.optional') }}</span></span>{{ ' ' }}
            <span v-if="aside || $slots['aside']" :class="['form-field__aside', { 'form-field__aside--below': asideBelow }]"><slot name="aside">{{ aside }}</slot></span>
        </span>
        <span class="form-field__control">
            <slot />
            <FieldError v-if="error">{{ error }}</FieldError>
            <span v-else-if="hint" class="form-field__hint">{{ hint }}</span>
        </span>
    </Label>
    <div v-else :class="['form-field', { 'form-field--invalid': error }]" role="group" :aria-labelledby="id" :aria-describedby="describedBy()">
        <VisuallyHidden v-if="hideLabel" :id="id">{{ label }}</VisuallyHidden>
        <div v-else class="form-field__line">
            <span class="form-field__title"><span :id="id" class="form-field__label">{{ label }}</span>{{ ' ' }}<span v-if="optional" class="form-field__optional">{{ t('ui.form.optional') }}</span></span>{{ ' ' }}
            <span v-if="aside || $slots['aside']" :id="asideId" :class="['form-field__aside', { 'form-field__aside--below': asideBelow }]"><slot name="aside">{{ aside }}</slot></span>
        </div>
        <div class="form-field__control">
            <slot />
            <FieldError v-if="error">{{ error }}</FieldError>
            <span v-else-if="hint" :id="hintId" class="form-field__hint">{{ hint }}</span>
        </div>
    </div>
</template>

<style scoped>
.form-field { display: flex; flex-direction: column; gap: var(--space-1); }
.form-field__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); min-width: 0; }
.form-field__control { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }

.form-field__title { min-width: 0; }
.form-field__label { overflow-wrap: anywhere; font-weight: 500; font-size: var(--font-size-md); color: var(--color-text); }
.form-field__optional { margin-left: var(--space-1); font-size: var(--font-size-sm); font-weight: 400; color: var(--color-subtle); }
.form-field__aside { margin-left: auto; font-size: var(--font-size-sm); color: var(--color-muted); text-align: right; }

.form-field__aside--below { flex-basis: 100%; margin-left: 0; text-align: left; }

.form-field__aside :deep(.icon-button) { margin-block: calc(-1 * var(--space-2)); }

.form-field--invalid :deep(:is(.control, .form-field__control > input)) { border-color: var(--color-danger); }

.form-field__hint { color: var(--color-muted); font-size: var(--font-size-sm); line-height: 1.4; }
</style>
