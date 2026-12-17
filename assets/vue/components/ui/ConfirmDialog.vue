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
import { useI18n } from 'vue-i18n';
import BaseButton from './BaseButton.vue';

const { t } = useI18n();

defineProps({
    title: { type: String, required: true },
    message: { type: String, default: undefined },
    confirmLabel: { type: String, default: undefined },
    cancelLabel: { type: String, default: undefined },
});
const open = defineModel('open', { type: Boolean, required: true });
const emit = defineEmits(['confirm', 'closeAutoFocus']);
</script>

<template>
    <AlertDialogRoot v-model:open="open">
        <AlertDialogPortal>
            <AlertDialogOverlay class="modal modal--dialog modal--alert">
                <AlertDialogContent class="modal__panel" @close-auto-focus="emit('closeAutoFocus', $event)">
                    <AlertDialogTitle class="modal__title">{{ title }}</AlertDialogTitle>
                    <AlertDialogDescription class="confirm-dialog__message">{{ message ?? t('ui.confirm.message') }}</AlertDialogDescription>
                    <div class="actions-row confirm-dialog__actions">
                        <AlertDialogCancel as-child><BaseButton variant="ghost">{{ cancelLabel ?? t('common.cancel') }}</BaseButton></AlertDialogCancel>
                        <AlertDialogAction as-child><BaseButton variant="danger" @click="emit('confirm')">{{ confirmLabel ?? t('ui.confirm.action') }}</BaseButton></AlertDialogAction>
                    </div>
                </AlertDialogContent>
            </AlertDialogOverlay>
        </AlertDialogPortal>
    </AlertDialogRoot>
</template>

<style>
.confirm-dialog__message { margin: 0; color: var(--color-muted); }
.confirm-dialog__actions { margin-top: var(--space-2); }
</style>
