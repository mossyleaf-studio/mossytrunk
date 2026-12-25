<script setup lang="ts">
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
import { holdActive } from '../../composables/holdFocus.ts';
import BaseButton from './BaseButton.vue';

const { t } = useI18n();

withDefaults(defineProps<{
    title: string;
    consequence?: string | undefined;
    message?: string | undefined;
    confirmLabel?: string | undefined;
    cancelLabel?: string | undefined;
    destructive?: boolean | undefined;
}>(), { consequence: undefined, message: '', confirmLabel: undefined, cancelLabel: undefined, destructive: false });
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [] }>();

let giveBack: ReturnType<typeof holdActive> = null;

watch(open, (value) => {
    if (!value) return;
    giveBack = holdActive();
}, { immediate: true, flush: 'sync' });

function restoreOpener(event: Event) {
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
