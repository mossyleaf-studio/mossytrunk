<script setup>
import { computed, useSlots } from 'vue';
import { Label } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import FieldError from './FieldError.vue';

const props = defineProps({
    label: { type: String, required: true },
    error: { type: String, default: null },
    hint: { type: String, default: null },
    optional: { type: Boolean, default: false },
    aside: { type: String, default: null },
    as: { type: String, default: 'label' },
});

const { t } = useI18n();
const id = `form-field-${Math.random().toString(36).slice(2, 9)}`;
const slots = useSlots();
const hasAside = computed(() => Boolean(props.aside) || Boolean(slots.aside));
const describedBy = computed(() => [hasAside.value ? asideId : null, !props.error && props.hint ? hintId : null].filter(Boolean).join(' ') || undefined);
const hintId = `${id}-hint`;
const asideId = `${id}-aside`;
</script>

<template>
    <Label v-if="as === 'label'" :class="['form-field', { 'form-field--invalid': error }]">
        <span class="form-field__line">
            <span class="form-field__title"><span class="form-field__label">{{ label }}</span>{{ ' ' }}<span v-if="optional" class="form-field__optional">{{ t('ui.form.optional') }}</span></span>{{ ' ' }}
            <span v-if="hasAside" class="form-field__aside"><slot name="aside">{{ aside }}</slot></span>
        </span>
        <span class="form-field__control">
            <slot />
            <FieldError v-if="error">{{ error }}</FieldError>
            <span v-else-if="hint" class="form-field__hint">{{ hint }}</span>
        </span>
    </Label>
    <div v-else :class="['form-field', { 'form-field--invalid': error }]" role="group" :aria-labelledby="id" :aria-describedby="describedBy">
        <div class="form-field__line">
            <span class="form-field__title"><span :id="id" class="form-field__label">{{ label }}</span>{{ ' ' }}<span v-if="optional" class="form-field__optional">{{ t('ui.form.optional') }}</span></span>{{ ' ' }}
            <span v-if="hasAside" :id="asideId" class="form-field__aside"><slot name="aside">{{ aside }}</slot></span>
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

.form-field__label { font-weight: 500; font-size: var(--font-size-md); color: var(--color-text); }
.form-field__optional { margin-left: var(--space-1); font-size: var(--font-size-sm); font-weight: 400; color: var(--color-subtle); }
.form-field__aside { margin: calc(-1 * var(--space-2)) 0 calc(-1 * var(--space-2)) auto; font-size: var(--font-size-sm); color: var(--color-muted); text-align: right; }

.form-field--invalid :deep(:is(.control, .form-field__control > input)) { border-color: var(--color-danger); }

.form-field__hint { color: var(--color-muted); font-size: var(--font-size-sm); line-height: 1.4; }
</style>
