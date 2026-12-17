<script setup>
import { ref } from 'vue';
import { useMutationBusy } from '../../composables/useMutation.js';
import BaseButton from './BaseButton.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import IconButton from './IconButton.vue';

const busy = useMutationBusy();

defineProps({
    label: { type: String, required: true },
    confirmLabel: { type: String, default: undefined },
    message: { type: String, default: undefined },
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
    <ConfirmDialog v-if="used" v-model:open="open" :title="label" :message="message" :confirm-label="confirmLabel" @confirm="emit('confirm')" @close-auto-focus="refocus" />
</template>
