<script setup>
import {
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogOverlay,
    AlertDialogPortal,
    AlertDialogRoot,
    AlertDialogTitle,
} from 'reka-ui';
import { watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { holdFocus, openerOf } from '../../composables/holdFocus.ts';
import BaseButton from './BaseButton.vue';

const { t } = useI18n();

defineProps({
    title: { type: String, required: true },
    consequence: { type: String, default: undefined },
    message: { type: String, default: '' },
    confirmLabel: { type: String, default: undefined },
    cancelLabel: { type: String, default: undefined },
    destructive: { type: Boolean, default: false },
});
const open = defineModel('open', { type: Boolean, required: true });
const emit = defineEmits(['confirm']);

let giveBack = null;

watch(open, (value) => {
    if (!value) return;
    const opener = openerOf(document.activeElement);
    giveBack = opener && holdFocus(opener);
}, { immediate: true, flush: 'sync' });

function restoreOpener(event) {
    if (!giveBack) return;
    event.preventDefault();
    giveBack(event.target);
}
</script>

<template>
    <AlertDialogRoot v-model:open="open">
        <AlertDialogPortal>
            <AlertDialogOverlay class="modal modal--dialog modal--alert">
                <AlertDialogContent class="modal__panel" @close-auto-focus="restoreOpener">
                    <AlertDialogTitle class="modal__title">{{ title }}</AlertDialogTitle>
                    <p v-if="consequence" class="confirm-dialog__consequence">{{ consequence }}</p>
                    <AlertDialogDescription class="confirm-dialog__message">{{ message }}</AlertDialogDescription>
                    <div class="actions-row confirm-dialog__actions">
                        <AlertDialogCancel as-child><BaseButton variant="ghost">{{ cancelLabel ?? t('common.cancel') }}</BaseButton></AlertDialogCancel>
                        <AlertDialogAction as-child><BaseButton :variant="destructive ? 'danger' : 'primary'" @click="emit('confirm')">{{ confirmLabel }}</BaseButton></AlertDialogAction>
                    </div>
                </AlertDialogContent>
            </AlertDialogOverlay>
        </AlertDialogPortal>
    </AlertDialogRoot>
</template>

<style>
.confirm-dialog__consequence { flex: none; margin: 0; font-size: var(--font-size-lg); font-weight: 600; font-variant-numeric: tabular-nums; }
.confirm-dialog__message { min-height: 0; margin: 0; overflow-y: auto; color: var(--color-muted); font-size: var(--font-size-md); }
.confirm-dialog__actions { flex: none; padding-top: var(--space-3); }
</style>
