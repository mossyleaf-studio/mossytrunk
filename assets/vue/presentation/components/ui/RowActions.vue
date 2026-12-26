<script setup lang="ts">
import { ref, type Component } from 'vue';
import { ChevronDown, MoreHorizontal } from '@lucide/vue';
import { DropdownMenuArrow, DropdownMenuContent, DropdownMenuItem, DropdownMenuPortal, DropdownMenuRoot, DropdownMenuSeparator, DropdownMenuTrigger } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { useMutationBusy } from '../../../application/useMutation.ts';
import BaseButton from './BaseButton.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import IconButton from './IconButton.vue';

interface RowAction {
    label: string;
    icon: Component;
    run: () => unknown;
    destructive?: boolean | undefined;
    disabled?: boolean | undefined;
    title?: string | undefined;
    message?: string | undefined;
    confirmLabel?: string | undefined;
}

withDefaults(defineProps<{ name: string; items: RowAction[]; label?: string | null | undefined }>(), { label: null });
const { t } = useI18n();
const busy = useMutationBusy();

const asking = ref<RowAction | null>(null);
const open = ref(false);

function choose(item: RowAction) {
    if (!item.destructive && !item.message) {
        item.run();
        return;
    }
    asking.value = item;
    open.value = true;
}
</script>

<template>
    <DropdownMenuRoot>
        <DropdownMenuTrigger as-child :disabled="busy">
            <BaseButton v-if="label" variant="secondary" :aria-label="t('ui.rowActions.labelled', { label, name })" aria-haspopup="menu">
                {{ label }} <ChevronDown size="1rem" aria-hidden="true" />
            </BaseButton>
            <IconButton v-else :icon="MoreHorizontal" :label="t('ui.rowActions.label', { name })" aria-haspopup="menu" />
        </DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent class="popover row-actions__content" align="end" :side-offset="4">
                <template v-for="item in items" :key="item.label">
                    <DropdownMenuSeparator v-if="item.destructive" class="row-actions__separator" />
                    <DropdownMenuItem :class="['popover__item', 'row-actions__item', { 'row-actions__item--danger': item.destructive }]" :disabled="item.disabled === true" @select="choose(item)">
                        <component :is="item.icon" size="1rem" :stroke-width="1.75" aria-hidden="true" />
                        {{ item.label }}
                    </DropdownMenuItem>
                </template>
                <DropdownMenuArrow :width="0" :height="0" />
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
    <ConfirmDialog
        v-if="asking"
        v-model:open="open"
        :title="asking.title ?? asking.label"
        :message="asking.message"
        :confirm-label="asking.confirmLabel"
        :destructive="asking.destructive"
        @confirm="asking.run()"
    />
</template>

<style>
.row-actions__content { min-width: 12rem; padding: var(--space-1); }
.row-actions__item { justify-content: flex-start; }
.row-actions__item--danger { color: var(--color-danger); }
.row-actions__separator { height: 0.0625rem; margin: var(--space-1) 0; background: var(--color-border); }
</style>
