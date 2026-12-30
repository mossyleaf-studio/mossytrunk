<script setup lang="ts">
import { ref, type Component } from 'vue';
import { vKeepFocus } from '../../composables/holdFocus.ts';
import { ignoreWhenUnavailable } from '../../composables/unavailableClick.ts';
import { useMutationBusy } from '../../../application/useMutation.ts';
import { TooltipArrow, TooltipContent, TooltipPortal, TooltipRoot, TooltipTrigger } from 'reka-ui';

defineOptions({ inheritAttrs: false });

const busy = useMutationBusy();
const button = ref<HTMLButtonElement | null>(null);
const open = ref(false);

function toggle(value: boolean) {
    const focusedInDialog = document.activeElement === button.value && button.value?.closest('[role="dialog"]');
    open.value = value && !focusedInDialog;
}

withDefaults(defineProps<{ icon: Component; label: string; variant?: 'default' | 'danger' | 'bordered' }>(), { variant: 'default' });
</script>

<template>
    <TooltipRoot :open="open" @update:open="toggle">
        <TooltipTrigger as-child>
            <button ref="button" v-keep-focus type="button" :class="['icon-button', `icon-button--${variant}`]" :aria-label="label" v-bind="$attrs" :disabled="undefined" :aria-disabled="busy || Boolean($attrs['disabled']) || undefined" @click.capture="ignoreWhenUnavailable">
                <component :is="icon" size="1.0625rem" :stroke-width="1.75" aria-hidden="true" />
            </button>
        </TooltipTrigger>
        <TooltipPortal>
            <TooltipContent class="icon-button__tooltip" side="top" :side-offset="4" @escape-key-down="open = false">
                {{ label }}
                <TooltipArrow class="icon-button__arrow" :width="8" :height="4" />
            </TooltipContent>
        </TooltipPortal>
    </TooltipRoot>
</template>

<style scoped>
.icon-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border: 0.0625rem solid transparent;
    border-radius: var(--radius);
    background: none;
    color: var(--color-muted);
    cursor: pointer;
    transition: color var(--transition), background var(--transition), border-color var(--transition), transform var(--duration-160) var(--ease-out);
}

@media (prefers-reduced-motion: no-preference) {
    .icon-button:active:not(:disabled, [aria-disabled="true"]) { transform: scale(0.97); }
}

.icon-button:hover { color: var(--color-ink); background: var(--color-bg); border-color: var(--color-border); }
.icon-button--danger:hover { color: var(--color-danger); background: var(--color-danger-soft); border-color: transparent; }
.icon-button:disabled, .icon-button[aria-disabled="true"] { opacity: 0.35; cursor: default; color: var(--color-muted); background: none; border-color: transparent; }
.icon-button--bordered { width: 2.375rem; height: auto; min-height: 2.375rem; border-color: var(--color-border-strong); background: var(--color-surface); }
.icon-button--bordered:hover { background: var(--color-surface); border-color: var(--color-ink); }
.icon-button--bordered:disabled, .icon-button--bordered[aria-disabled="true"] { background: var(--color-surface); border-color: var(--color-border-strong); }
</style>

<style>
.icon-button__tooltip {
    z-index: var(--z-tooltip);
    padding: var(--space-1) var(--space-2);
    border-radius: var(--radius-inner);
    background: var(--color-ink);
    color: var(--color-surface);
    font-size: var(--font-size-sm);
    animation: fade-in var(--transition);
}

.icon-button__arrow { fill: var(--color-ink); }
</style>
