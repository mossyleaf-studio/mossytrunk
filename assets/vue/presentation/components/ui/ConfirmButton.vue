<script setup lang="ts">
import { ref, type Component } from 'vue';
import { useI18n } from 'vue-i18n';
import { useMutationBusy } from '../../../application/useMutation.ts';
import BaseButton from './BaseButton.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import IconButton from './IconButton.vue';

const busy = useMutationBusy();
const { t } = useI18n();

withDefaults(defineProps<{
    label: string;
    title?: string | undefined;
    consequence?: string | undefined;
    message: string;
    confirmLabel?: string | undefined;
    cancelLabel?: string | undefined;
    destructive?: boolean;
    icon?: Component | null | undefined;
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'delete' | 'link' | 'inverse';
    loading?: boolean;
    disabled?: boolean;
}>(), {
    title: undefined,
    consequence: undefined,
    confirmLabel: undefined,
    cancelLabel: undefined,
    destructive: false,
    icon: null,
    variant: 'ghost',
    loading: false,
    disabled: false,
});
const emit = defineEmits<{ confirm: [] }>();

const used = ref(false);
const open = ref(false);

function ask({ currentTarget }: MouseEvent) {
    if (currentTarget instanceof HTMLElement) currentTarget.focus();
    used.value = true;
    open.value = true;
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
    />
</template>
