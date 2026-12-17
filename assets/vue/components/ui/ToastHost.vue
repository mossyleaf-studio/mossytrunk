<script setup>
import { X } from '@lucide/vue';
import { ToastClose, ToastDescription, ToastProvider, ToastRoot, ToastViewport } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { useToast } from '../../composables/useToast.js';

const { t } = useI18n();

const { toasts, dismiss } = useToast();

function onOpenChange(id, open) {
    if (!open) {
        dismiss(id);
    }
}
</script>

<template>
    <ToastProvider :label="t('ui.toast.label')" swipe-direction="right">
        <ToastRoot
            v-for="toast in toasts"
            :key="toast.id"
            :duration="toast.duration"
            :type="toast.type === 'error' ? 'foreground' : 'background'"
            :class="['toast', `toast--${toast.type}`]"
            data-test="toast"
            @update:open="onOpenChange(toast.id, $event)"
        >
            <ToastDescription class="toast__message">{{ toast.message }}</ToastDescription>
            <a v-if="toast.link" class="toast__link" :href="toast.link.href" target="_blank" rel="noopener">{{ toast.link.label }}</a>
            <ToastClose class="toast__close" :aria-label="t('common.close')"><X size="1rem" aria-hidden="true" /></ToastClose>
        </ToastRoot>
        <ToastViewport class="toast-host" />
    </ToastProvider>
</template>

<style>
.toast-host {
    position: fixed;
    right: var(--space-4);
    bottom: var(--space-4);
    z-index: var(--z-toast);
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    width: min(26.25rem, calc(100vw - 2 * var(--space-4)));
    margin: 0;
    padding: 0;
    list-style: none;
    outline: none;
}

.toast {
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    border-radius: var(--radius);
    background: var(--color-surface);
    border-left: 0.25rem solid var(--color-accent);
    box-shadow: var(--shadow);
}

.toast--error { border-left-color: var(--color-danger); }
.toast--warning { border-left-color: var(--color-warning); }
.toast--info { border-left-color: var(--color-muted); }

.toast__message { flex: 1; }

.toast__link {
    color: var(--color-ink);
    font-weight: 600;
    text-decoration: underline;
    white-space: nowrap;
}

.toast__close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: none;
    background: none;
    cursor: pointer;
    color: var(--color-muted);
    line-height: 1;
}

.toast__close:hover { color: var(--color-ink); }

.toast[data-state="open"] { animation: toast-in var(--transition); }
.toast[data-state="closed"] { animation: toast-out var(--transition); }
.toast[data-swipe="move"] { transform: translateX(var(--reka-toast-swipe-move-x)); }
.toast[data-swipe="end"] { animation: toast-swipe-out var(--transition); }

@keyframes toast-in { from { opacity: 0; transform: translateY(0.5rem); } }
@keyframes toast-out { to { opacity: 0; transform: translateY(0.5rem); } }
@keyframes toast-swipe-out {
    from { transform: translateX(var(--reka-toast-swipe-end-x)); }
    to { opacity: 0; transform: translateX(100%); }
}
</style>
