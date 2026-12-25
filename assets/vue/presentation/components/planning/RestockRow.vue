<script setup lang="ts">
import { Clock, Pencil, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import { useMutationBusy } from '../../../application/useMutation.ts';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import IconButton from '../ui/IconButton.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { formatDate } from '../../../i18n/useDate.ts';
import { orderRestockUrl } from '../../composables/planningLinks.ts';
import type { Restock, StepState } from '../../../domain/planning.ts';

withDefaults(defineProps<{
    restock: Restock;
    editable?: boolean | undefined;
}>(), { editable: false });
const emit = defineEmits<{ tick: [restock: Restock, done: boolean]; edit: [restock: Restock]; cancel: [restock: Restock] }>();
const { t } = useI18n();
const busy = useMutationBusy();

const ICONS: Partial<Record<StepState, typeof Clock>> = { upcoming: Clock };
const TONES: Partial<Record<StepState, 'danger' | 'neutral' | 'success'>> = { late: 'danger', upcoming: 'neutral', done: 'success' };
</script>

<template>
    <li class="restock-row">
        <BaseCheckbox :model-value="restock.ordered" :aria-label="t('planning.restock.item.ordered')" :unavailable="busy" @update:model-value="emit('tick', restock, $event)" />
        <span class="restock-row__what">
            <span class="restock-row__label">{{ t('planning.restock.item.title', { supplier: restock.supplier.name }) }}</span>
            <span v-if="restock.note" class="restock-row__meta">· {{ restock.note }}</span>
        </span>
        <span class="restock-row__when">{{ t('planning.restock.item.orderBy', { day: formatDate(restock.orderBy) }) }}</span>
        <StatusBadge :tone="TONES[restock.state] ?? 'neutral'" :icon="ICONS[restock.state] ?? null">{{ t(`planning.restock.states.${restock.state}`, { day: formatDate(restock.orderedOn) }) }}</StatusBadge>
        <span class="restock-row__order">
            <BaseButton v-if="!restock.ordered" variant="secondary" :href="orderRestockUrl(restock)">{{ t('planning.restock.item.order') }}</BaseButton>
            <a v-else-if="restock.supplierOrder" :href="`/supplier-orders/${restock.supplierOrder.id}`">{{ restock.supplierOrder.reference }}</a>
        </span>
        <span class="restock-row__actions">
            <IconButton v-if="editable" :icon="Pencil" :label="t('planning.restock.item.edit', { supplier: restock.supplier.name })" @click="emit('edit', restock)" />
            <ConfirmButton
                destructive
                :icon="Trash2"
                :label="t('planning.restock.item.cancel', { supplier: restock.supplier.name })"
                :title="t('planning.restock.item.cancelTitle', { item: t('planning.restock.item.title', { supplier: restock.supplier.name }) })"
                :confirm-label="t('planning.restock.item.confirmCancel')"
                :message="t('planning.restock.item.cancelMessage')"
                @confirm="emit('cancel', restock)"
            />
        </span>
    </li>
</template>

<style scoped>
.restock-row { display: grid; grid-template-columns: 1.5rem minmax(8rem, 1fr) 11rem 12rem 11.5rem 4.5rem; align-items: center; gap: var(--space-3); min-height: 3.5rem; padding: 0; border-top: 0.0625rem solid var(--color-border); }
.restock-row:first-child { border-top: none; }
.restock-row__what { min-width: 0; padding: var(--space-2) 0; overflow-wrap: anywhere; }
.restock-row__label { color: var(--color-ink); font-weight: 600; }
.restock-row__meta { margin-left: var(--space-1); color: var(--color-muted); }
.restock-row__when { color: var(--color-muted); font-size: var(--font-size-sm); font-variant-numeric: tabular-nums; text-align: right; }
.restock-row__order { font-size: var(--font-size-sm); }
.restock-row :deep(.status-badge) { justify-self: start; }
.restock-row__actions { display: flex; align-items: center; justify-content: flex-end; gap: var(--space-2); }

@container (max-width: 54rem) {
    .restock-row { grid-template-columns: auto minmax(0, 1fr); padding: var(--space-2) 0; }
    .restock-row > :nth-child(n + 3) { grid-column: 2; justify-self: start; }
}
</style>
