<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, type Component } from 'vue';
import { CircleAlert, CircleCheck, Info, TriangleAlert, X } from '@lucide/vue';
import { ToastAction, ToastClose, ToastDescription, ToastProvider, ToastRoot, ToastViewport } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { holdFocus } from '../../composables/holdFocus.ts';
import { useToast, type ToastType } from '../../../application/useToast.ts';

const { t } = useI18n();

const ICONS: Record<ToastType, Component> = { success: CircleCheck, error: CircleAlert, warning: TriangleAlert, info: Info };
const { toasts, dismiss } = useToast();

let giveBack: ReturnType<typeof holdFocus> | null = null;

function rememberOrigin(event: FocusEvent) {
    const origin = event.relatedTarget;
    if (origin instanceof HTMLElement && !origin.closest('.toast-host')) giveBack = holdFocus(origin);
}

function onOpenChange(id: number, open: boolean) {
    if (open) return;
    const host = document.querySelector('.toast-host');
    const held = host?.contains(document.activeElement);
    dismiss(id);
    if (held) void nextTick(() => giveBack?.(host));
}

function takeEscapeOverPopIn(event: KeyboardEvent) {
    if (event.key !== 'Escape' || !document.querySelector('.modal')) return;
    const error = toasts.findLast((toast) => toast.type === 'error');
    if (!error) return;
    event.preventDefault();
    event.stopPropagation();
    dismiss(error.id);
}

onMounted(() => window.addEventListener('keydown', takeEscapeOverPopIn, true));
onBeforeUnmount(() => window.removeEventListener('keydown', takeEscapeOverPopIn, true));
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
            <component :is="ICONS[toast.type]" class="toast__icon" size="1rem" aria-hidden="true" />
            <ToastDescription class="toast__message">{{ toast.message }}</ToastDescription>
            <ToastAction v-if="toast.action" class="toast__action" :alt-text="t('common.undo')" @mousedown.prevent @click="toast.action.run()">{{ t('common.undo') }}</ToastAction>
            <a v-if="toast.link" class="toast__link" :href="toast.link.href" target="_blank" rel="noopener">{{ toast.link.label }}</a>
            <ToastClose class="toast__close" @mousedown.prevent :aria-label="t('common.close')"><X size="1rem" aria-hidden="true" /></ToastClose>
        </ToastRoot>
        <ToastViewport class="toast-host" @focusin="rememberOrigin" />
    </ToastProvider>
</template>

<style>
.toast-host {
    position: fixed;
    right: var(--space-4);
    bottom: var(--space-4);
    z-index: var(--z-toast);
    width: min(20rem, calc(100vw - 2 * var(--space-4)));
    margin: 0;
    padding: 0;
    list-style: none;
    outline: none;
}

.toast {
    position: absolute;
    right: 0;
    bottom: 0;
    width: 100%;
    translate: 0 calc(-1 * (var(--reka-toast-offset-y) + var(--reka-toast-index) * var(--space-2)));
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    border-radius: var(--radius);
    background: var(--color-surface);
    box-shadow: var(--shadow);
    pointer-events: auto;
}

.toast::after { content: ''; position: absolute; top: 100%; right: 0; left: 0; height: var(--space-2); }

.toast__icon { flex: none; margin-top: var(--space-1); color: var(--color-accent); }
.toast--error .toast__icon { color: var(--color-danger); }
.toast--warning .toast__icon { color: var(--color-warning); }
.toast--info .toast__icon { color: var(--color-muted); }

.toast__message { flex: 1; min-width: 0; overflow-wrap: anywhere; }

.toast__action {
    flex: none;
    padding: 0;
    border: none;
    background: none;
    color: var(--color-accent-strong);
    font-weight: 600;
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 0.1875rem;
}

.toast__link {
    color: var(--color-ink);
    font-weight: 600;
    text-decoration: underline;
    white-space: nowrap;
}

.toast__close {
    display: inline-flex;
    flex: none;
    align-items: center;
    justify-content: center;
    width: 1.5rem;
    height: 1.5rem;
    border: none;
    background: none;
    cursor: pointer;
    color: var(--color-muted);
    line-height: 1;
}

.toast__close:hover { color: var(--color-ink); }

.toast[data-swipe="move"] { transform: translateX(var(--reka-toast-swipe-move-x)); }

@media (prefers-reduced-motion: no-preference) {
    .toast { transition: translate var(--duration-240) var(--ease-in-out); }
    .toast[data-state="open"] { animation: toast-in var(--transition); }
    .toast[data-state="closed"] { animation: toast-out var(--transition); }
    .toast[data-swipe="end"] { animation: toast-swipe-out var(--transition); }
}

@keyframes toast-in { from { opacity: 0; transform: translateY(0.5rem); } }
@keyframes toast-out { to { opacity: 0; transform: translateY(0.5rem); } }
@keyframes toast-swipe-out {
    from { transform: translateX(var(--reka-toast-swipe-end-x)); }
    to { opacity: 0; transform: translateX(100%); }
}
</style>
