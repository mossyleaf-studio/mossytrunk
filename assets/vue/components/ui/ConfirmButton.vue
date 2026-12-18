<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutationBusy } from '../../composables/useMutation.ts';
import BaseButton from './BaseButton.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import IconButton from './IconButton.vue';

const busy = useMutationBusy();
const { t } = useI18n();

defineProps({
    label: { type: String, required: true },
    title: { type: String, default: undefined },
    consequence: { type: String, default: undefined },
    message: { type: String, required: true },
    confirmLabel: { type: String, default: undefined },
    cancelLabel: { type: String, default: undefined },
    destructive: { type: Boolean, default: false },
    icon: { type: [Object, Function], default: null },
    variant: { type: String, default: 'ghost' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['confirm']);

let trigger = null;
const used = ref(false);
const open = ref(false);

function ask(event) {
    trigger = event.currentTarget;
    used.value = true;
    open.value = true;
}

function refocus(event) {
    event.preventDefault();
    trigger?.focus();
}
</script>

<template>
    <IconButton v-if="icon" :icon="icon" :label="label" variant="danger" aria-haspopup="dialog" @click="ask" />
    <BaseButton v-else :variant="variant" :loading="loading" :disabled="disabled || busy" aria-haspopup="dialog" @click="ask">{{ label }}</BaseButton>
    <ConfirmDialog
        v-if="used"
        v-model:open="open"
        :title="title ?? t('ui.confirm.title', { action: label })"
        :consequence="consequence"
        :message="message"
        :confirm-label="confirmLabel ?? label"
        :cancel-label="cancelLabel"
        :destructive="destructive"
        @confirm="emit('confirm')"
        @close-auto-focus="refocus"
    />
</template>
