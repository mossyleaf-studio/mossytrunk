<script setup lang="ts">
import { computed } from 'vue';
import { Ungroup } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import IconButton from '../ui/IconButton.vue';
import { formatCents } from '../../../i18n/useMoney.ts';
import type { Balance } from '../../../domain/supplierOrderGroups.ts';
import type { Currency } from '../../../domain/supplierOrder.ts';
import type { Cents } from '../../../domain/cents.ts';

const { t } = useI18n();

const props = withDefaults(defineProps<{
    id: string;
    balance: Balance;
    currency: Currency;
    title: string;
    lineCount: number;
    itemCount: number;
    priceError?: string | null | undefined;
}>(), { priceError: null });
const price = defineModel<Cents | null>('price', { default: null });
const emit = defineEmits<{ ungroup: [] }>();

const mismatch = computed(() => {
    const { state, sum, gap } = props.balance;
    if (state !== 'missing' && state !== 'over') return null;
    const money = (cents: number) => formatCents(cents, props.currency);
    return t(`purchasing.form.group.${state}`, { sum: money(sum), gap: money(Math.abs(gap)) });
});
const message = computed(() => props.priceError ?? mismatch.value ?? '');
const summary = computed(() => t('purchasing.form.group.summary', {
    lines: t('purchasing.form.group.lines', { count: props.lineCount }, props.lineCount),
    items: t('purchasing.form.group.items', { count: props.itemCount }, props.itemCount),
}));
</script>

<template>
    <fieldset :class="['supplier-order-group', { 'supplier-order-group--red': message }]" :aria-labelledby="`group-title-${id}`">
        <legend class="supplier-order-group__legend">
            <span :id="`group-title-${id}`" class="supplier-order-group__title">{{ title }}</span>
            <IconButton :icon="Ungroup" :label="t('purchasing.form.group.ungroup', { group: title })" @click="emit('ungroup')" />
        </legend>
        <slot />
        <div class="supplier-order-group__footer">
            <span class="supplier-order-group__count">{{ summary }}</span>
            <span class="supplier-order-group__label" aria-hidden="true">{{ t('purchasing.form.group.price') }}</span>
            <BaseMoneyField v-model="price" class="supplier-order-group__price" :currency="currency" :data-group-price="id" :aria-label="t('purchasing.form.group.price')" :aria-describedby="message ? `group-status-${id}` : null" />
        </div>
        <p :id="`group-status-${id}`" class="supplier-order-group__status" aria-live="polite">{{ message }}</p>
    </fieldset>
</template>

<style scoped>
.supplier-order-group {
    min-width: 0;
    margin: 0;
    padding: var(--space-1) var(--space-4) var(--space-2);
    border: 0.0625rem solid var(--color-subtle);
    border-radius: var(--radius);
}

.supplier-order-group--red { border-color: var(--color-danger); }

.supplier-order-group__legend {
    display: flex;
    align-items: center;
    gap: var(--space-1);
    padding: 0 var(--space-1) 0 var(--space-2);
}

.supplier-order-group__title { color: var(--color-ink); font-size: var(--font-size-md); font-weight: 600; }
.supplier-order-group--red .supplier-order-group__title,
.supplier-order-group--red .supplier-order-group__status { color: var(--color-danger); }

.supplier-order-group__footer {
    display: grid;
    grid-template-columns: var(--supplier-order-tracks);
    align-items: center;
    column-gap: var(--space-2);
    padding-top: var(--space-2);
    border-top: 0.0625rem solid var(--color-border);
}

.supplier-order-group__count { grid-area: 1 / 1 / 2 / 3; color: var(--color-muted); font-size: var(--font-size-sm); font-variant-numeric: tabular-nums; }

.supplier-order-group__label {
    grid-area: 1 / 2 / 2 / -3;
    justify-self: end;
    font-size: var(--font-size-md);
    font-weight: 600;
    white-space: nowrap;
}

.supplier-order-group__price { grid-area: 1 / -3 / 2 / -1; font-weight: 600; }
.supplier-order-group__price :deep(.control) { min-height: 2rem; padding-block: 0; }
.supplier-order-group--red .supplier-order-group__price :deep(.control) { border-color: var(--color-danger); }

@media (max-width: 56rem) {
    .supplier-order-group__footer { grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr); row-gap: var(--space-2); }
    .supplier-order-group__count { grid-area: 1 / 1 / 2 / -1; }
    .supplier-order-group__label { grid-area: 2 / 1; }
    .supplier-order-group__price { grid-area: 2 / 2; }
}

.supplier-order-group__status {
    margin: 0;
    padding-top: var(--space-1);
    font-size: var(--font-size-sm);
    font-variant-numeric: tabular-nums;
    text-align: right;
}
</style>
