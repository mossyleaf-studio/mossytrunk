<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import { vKeepFocus } from '../../composables/holdFocus.ts';
import { ignoreWhenUnavailable } from '../../composables/unavailableClick.ts';

withDefaults(defineProps<{
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'delete' | 'link' | 'inverse';
    type?: 'button' | 'submit' | 'reset';
    loading?: boolean;
    disabled?: boolean;
    href?: string | null | undefined;
    keepFocus?: boolean;
    saved?: boolean | undefined;
}>(), { variant: 'primary', type: 'button', loading: false, disabled: false, href: null, keepFocus: true, saved: undefined });
</script>

<template>
    <a v-if="href" :href="href" :class="['button', `button--${variant}`]"><Trash2 v-if="variant === 'delete'" size="1rem" aria-hidden="true" /><slot /></a>
    <button
        v-else
        v-keep-focus="keepFocus"
        :type="type"
        :class="['button', `button--${variant}`, { 'button--loading': loading }]"
        :aria-disabled="disabled || loading || undefined"
        @click.capture="ignoreWhenUnavailable"
    >
        <span class="button__content">
            <span :class="['button__label', { 'button__label--replaced': saved }]"><Trash2 v-if="variant === 'delete'" size="1rem" aria-hidden="true" /><slot /></span>
            <span v-if="saved !== undefined" :class="['button__saved', { 'button__saved--shown': saved }]">
                <svg class="button__tick" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5" pathLength="1" /></svg>
                {{ $t('common.saved') }}
            </span>
        </span>
        <span v-if="loading" class="button__spinner" aria-hidden="true" />
    </button>
</template>

<style scoped>
.button {
    position: relative;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-2);
    min-height: 2.375rem;
    padding: var(--space-2) var(--space-4);
    border: 0.0625rem solid transparent;
    border-radius: var(--radius);
    cursor: pointer;
    font-weight: 600;
    font-size: var(--font-size-md);
    letter-spacing: 0.009rem;
    transition: background var(--transition), border-color var(--transition), color var(--transition), opacity var(--transition), transform var(--duration-160) var(--ease-out);
}

.button:disabled, .button[aria-disabled="true"] { opacity: 0.5; cursor: not-allowed; }

.button--primary { background: var(--color-accent); color: var(--color-on-accent); }
.button--primary:hover:not(:disabled, [aria-disabled="true"]) { background: var(--color-accent-strong); }

.button--secondary { background: var(--color-surface); border-color: var(--color-border-strong); color: var(--color-ink); }
.button--secondary:hover:not(:disabled, [aria-disabled="true"]) { border-color: var(--color-ink); }

.button--danger { background: var(--color-surface); border-color: var(--color-danger); color: var(--color-danger); }
.button--danger:hover:not(:disabled, [aria-disabled="true"]) { background: var(--color-danger-soft); }

.button--delete { background: none; color: var(--color-danger); }
.button--delete:hover:not(:disabled, [aria-disabled="true"]) { background: var(--color-danger-soft); }

.button--ghost { min-height: auto; background: none; color: var(--color-muted); padding: var(--space-1) var(--space-2); font-weight: 500; }
.button--ghost:hover:not(:disabled, [aria-disabled="true"]) { color: var(--color-ink); text-decoration: underline; text-underline-offset: 0.1875rem; }

.button--link { min-height: auto; background: none; color: var(--color-accent-strong); padding: 0; font-weight: 500; text-decoration: underline; text-underline-offset: 0.1875rem; }
.button--link:hover:not(:disabled, [aria-disabled="true"]) { color: var(--color-ink); }

.button--inverse { min-height: auto; background: none; color: color-mix(in oklch, var(--color-surface) 85%, var(--color-ink)); padding: var(--space-1) var(--space-2); font-weight: 500; }
.button--inverse:hover:not(:disabled, [aria-disabled="true"]) { color: var(--color-surface); text-decoration: underline; text-underline-offset: 0.1875rem; }

@media (prefers-reduced-motion: no-preference) {
    .button:active:not(:disabled, [aria-disabled="true"], .button--link, .button--ghost) { transform: scale(0.97); }
    .button__saved--shown path { stroke-dasharray: 1; animation: button-tick var(--duration-240) var(--ease-out); }
}

.button__content { display: inline-grid; justify-items: center; }
.button__label,
.button__saved { grid-area: 1 / 1; display: inline-flex; align-items: center; justify-content: center; gap: var(--space-2); }
.button__saved { gap: var(--space-1); visibility: hidden; }
.button__saved--shown { visibility: visible; }
.button__label--replaced { visibility: hidden; }
.button--loading .button__content { opacity: 0; }
.button__tick { width: 0.875rem; height: 0.875rem; fill: none; stroke: currentColor; stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }

@keyframes button-tick { from { stroke-dashoffset: 1; } }

.button__spinner {
    position: absolute;
    inset: 0;
    margin: auto;
    width: 0.85rem;
    height: 0.85rem;
    border: 0.125rem solid currentColor;
    border-right-color: transparent;
    border-radius: 50%;
    animation: button-spin 0.7s linear infinite;
}

@keyframes button-spin { to { transform: rotate(360deg); } }
</style>
