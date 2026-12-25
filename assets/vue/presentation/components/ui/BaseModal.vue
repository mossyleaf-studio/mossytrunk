<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { X } from '@lucide/vue';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { commitTypedNumber } from '../../composables/commitBeforeClick.ts';
import { holdActive, vKeepFocus } from '../../composables/holdFocus.ts';
import { provideModalDirty } from '../../../application/dirtyForms.ts';
import { useToast } from '../../../application/useToast.ts';
import ConfirmDialog from './ConfirmDialog.vue';

const { t } = useI18n();

const props = defineProps({
    title: { type: String, required: true },
    variant: { type: String, default: 'dialog' },
    size: { type: String, default: 'md' },
    context: { type: String, default: undefined },
    focusField: { type: Boolean, default: true },
    stacked: { type: Boolean, default: false },
});
const open = defineModel('open', { type: Boolean, required: true });

const dirty = provideModalDirty();
const discarding = ref(false);
let giveBack = null;

const { toasts } = useToast();
const lastSeenToast = ref(0);
const signIn = computed(() => toasts.findLast((toast) => toast.link && toast.id > lastSeenToast.value)?.link);

watch(open, (value) => {
    if (!value) return;
    giveBack = holdActive();
    lastSeenToast.value = toasts.at(-1)?.id ?? 0;
}, { immediate: true, flush: 'sync' });

async function requestOpen(value) {
    if (!value) {
        commitTypedNumber();
        await nextTick();
    }
    if (!value && dirty.value) {
        discarding.value = true;
        return;
    }
    open.value = value;
}

const FIELD = '.modal__body :is(input:not([type="hidden"], [aria-hidden="true"]), textarea, [role="combobox"]):not(:disabled)';
const SUBMIT = '.modal__body button[type="submit"]:not(:disabled, [aria-disabled="true"])';

function focusFirstField(event) {
    event.preventDefault();
    const target = props.focusField && (event.target.querySelector(FIELD) ?? event.target.querySelector(SUBMIT));
    (target || event.target).focus({ preventScroll: !target });
}

function restoreTrigger(event) {
    if (!giveBack) return;
    event.preventDefault();
    giveBack(document.activeElement?.closest('[role="alertdialog"]') ?? event.target);
}

function closeIfFieldKeptEscape(event) {
    if (event.defaultPrevented) requestOpen(false);
}

function keepWhenDirtyOrOnMessage(event) {
    if (dirty.value || event.detail.originalEvent.target.closest('.toast')) event.preventDefault();
}
</script>

<template>
    <DialogRoot :open="open" @update:open="requestOpen">
        <DialogPortal>
            <DialogOverlay :class="['modal', `modal--${props.variant}`, `modal--${props.size}`, { 'modal--stacked': props.stacked }]">
                <DialogContent
                    class="modal__panel"
                    v-bind="context ? {} : { 'aria-describedby': undefined }"
                    @open-auto-focus="focusFirstField"
                    @close-auto-focus="restoreTrigger"
                    @escape-key-down="closeIfFieldKeptEscape"
                    @interact-outside="keepWhenDirtyOrOnMessage"
                >
                    <header class="modal__header">
                        <div class="modal__heading">
                            <DialogTitle class="modal__title">{{ title }}</DialogTitle>
                            <DialogDescription v-if="context" class="modal__context">{{ context }}</DialogDescription>
                        </div>
                        <DialogClose class="modal__close" :aria-label="t('common.close')"><X size="1rem" aria-hidden="true" /></DialogClose>
                    </header>
                    <p v-if="signIn" class="modal__sign-in"><a v-keep-focus :href="signIn.href" target="_blank" rel="noopener">{{ signIn.label }}</a></p>
                    <div class="modal__body"><slot /></div>
                </DialogContent>
            </DialogOverlay>
        </DialogPortal>
        <ConfirmDialog
            v-model:open="discarding"
            :title="t('ui.discard.title')"
            :message="t('ui.discard.message')"
            destructive
            :confirm-label="t('ui.discard.action')"
            :cancel-label="t('ui.discard.keep')"
            @confirm="open = false"
        />
    </DialogRoot>
</template>
