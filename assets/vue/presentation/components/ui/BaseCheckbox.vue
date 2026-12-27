<script setup lang="ts">
import { Check } from '@lucide/vue';
import { CheckboxIndicator, CheckboxRoot } from 'reka-ui';
import { vKeepFocus } from '../../composables/holdFocus.ts';
import { ignoreWhenUnavailable } from '../../composables/unavailableClick.ts';

withDefaults(defineProps<{ unavailable?: boolean; drawn?: boolean }>(), { unavailable: false, drawn: false });
const emit = defineEmits<{ 'update:modelValue': [checked: boolean] }>();
</script>

<template>
    <CheckboxRoot as-child @update:model-value="emit('update:modelValue', $event === true)">
        <button v-keep-focus type="button" :class="['checkbox', { 'checkbox--drawn': drawn }]" :aria-disabled="unavailable || undefined" @click.capture="ignoreWhenUnavailable">
            <CheckboxIndicator class="checkbox__indicator" :force-mount="drawn">
                <Check size="0.75rem" :stroke-width="3" aria-hidden="true" />
            </CheckboxIndicator>
        </button>
    </CheckboxRoot>
</template>

<style scoped>
.checkbox {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 1.125rem;
    height: 1.125rem;
    padding: 0;
    border: 0.0625rem solid var(--color-border-strong);
    border-radius: var(--radius-sm);
    background: var(--color-surface);
    color: var(--color-on-accent);
    cursor: pointer;
    transition: background var(--transition), border-color var(--transition);
}

.checkbox:hover:not([data-disabled], [aria-disabled="true"]) { border-color: var(--color-ink); }
.checkbox[data-state="checked"] { background: var(--color-accent); border-color: var(--color-accent); }
.checkbox[data-disabled], .checkbox[aria-disabled="true"] { opacity: 0.6; cursor: not-allowed; }
.checkbox__indicator { display: inline-flex; }
.checkbox--drawn :deep(path) { stroke-dasharray: 23; }
.checkbox--drawn[data-state="unchecked"] .checkbox__indicator { opacity: 0; }
.checkbox--drawn[data-state="unchecked"] :deep(path) { stroke-dashoffset: 23; }

@media (prefers-reduced-motion: no-preference) {
    .checkbox--drawn :deep(path) { transition: stroke-dashoffset var(--duration-160) var(--ease-out); }
    .checkbox--drawn[data-state="unchecked"] .checkbox__indicator { transition: opacity var(--duration-160) var(--ease-out); }
}

@media (prefers-reduced-motion: reduce) {
    .checkbox--drawn { transition: none; }
}
</style>
