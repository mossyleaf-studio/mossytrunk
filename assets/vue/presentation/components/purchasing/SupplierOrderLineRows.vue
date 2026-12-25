<script setup lang="ts">
import { X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import IconButton from '../ui/IconButton.vue';
import { lineKey } from '../../../domain/supplierOrderGroups.ts';
import { formatCents } from '../../../i18n/useMoney.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { Currency, SupplierOrderFormLine } from '../../../domain/supplierOrder.ts';
import type { FieldErrors } from '../../composables/useFormSubmit.ts';
import { present } from '../../../domain/present.ts';

const { t } = useI18n();

const props = withDefaults(defineProps<{
    indices: number[];
    selected: string[];
    prices: (Cents | null)[];
    unitCosts: Cents[];
    currency: Currency;
    received?: boolean | undefined;
    errors: FieldErrors;
}>(), { received: false });
const lines = defineModel<SupplierOrderFormLine[]>('lines', { required: true });
const emit = defineEmits<{ toggle: [key: string]; remove: [index: number] }>();

const lineAt = (index: number) => present(lines.value[index]);
const lineError = (index: number) => props.errors[`lines[${index}].quantity`] ?? props.errors[`lines[${index}].totalPrice`] ?? props.errors[`lines[${index}].received`];
const isOpen = (index: number) => Boolean(lineAt(index).group) && lineAt(index).totalPrice === null;
const share = (index: number) => {
    const price = props.prices[index];
    return isOpen(index) && price !== null && price !== undefined ? formatCents(price, props.currency) : null;
};
</script>

<template>
    <table class="supplier-order-rows">
        <thead class="supplier-order-rows__head">
            <tr>
                <th class="supplier-order-rows__heading supplier-order-rows__heading--quantity">{{ t('purchasing.form.quantity') }}</th>
                <th v-if="received" class="supplier-order-rows__heading supplier-order-rows__heading--received">{{ t('purchasing.form.received') }}</th>
                <th class="supplier-order-rows__heading supplier-order-rows__heading--price">{{ t('purchasing.form.totalPrice') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="index in indices" :key="lineKey(lineAt(index))" class="supplier-order-rows__line">
                <td class="supplier-order-rows__check">
                    <BaseCheckbox :model-value="selected.includes(lineKey(lineAt(index)))" :aria-label="t('purchasing.form.group.select', { label: lineAt(index).label })" @update:model-value="emit('toggle', lineKey(lineAt(index)))" />
                </td>
                <td class="supplier-order-rows__label" :title="lineAt(index).label">{{ lineAt(index).label }}</td>
                <td class="supplier-order-rows__unit-cost">{{ t('purchasing.form.perUnit', { amount: formatCents(unitCosts[index]) }) }}</td>
                <td class="supplier-order-rows__quantity"><span class="supplier-order-rows__caption" aria-hidden="true">{{ t('purchasing.form.quantity') }}</span><BaseNumberField v-model="lineAt(index).quantity" :min="1" :label="t('purchasing.form.quantityOf', { label: lineAt(index).label })" /></td>
                <td v-if="received" class="supplier-order-rows__received"><span class="supplier-order-rows__caption" aria-hidden="true">{{ t('purchasing.form.received') }}</span><BaseNumberField v-model="lineAt(index).received" :min="0" :label="t('purchasing.form.receivedOf', { label: lineAt(index).label })" /></td>
                <td class="supplier-order-rows__price">
                    <span class="supplier-order-rows__caption" aria-hidden="true">{{ t('purchasing.form.totalPrice') }}</span>
                    <BaseMoneyField v-model="lineAt(index).totalPrice" :currency="currency" :placeholder="share(index) ?? (isOpen(index) ? t('purchasing.form.group.auto') : undefined)" :data-line-price="index" :aria-label="t('purchasing.form.totalPriceOf', { label: lineAt(index).label })" :aria-describedby="share(index) ? `line-share-${index}` : null" />
                    <small v-if="share(index)" :id="`line-share-${index}`" class="supplier-order-rows__share">{{ t('purchasing.form.group.share', { amount: share(index) }) }}</small>
                </td>
                <td class="supplier-order-rows__remove"><IconButton :icon="X" :label="t('purchasing.form.remove', { label: lineAt(index).label })" @click="emit('remove', index)" /></td>
                <td v-if="lineError(index)" class="supplier-order-rows__error" role="alert">{{ lineError(index) }}</td>
            </tr>
        </tbody>
    </table>
</template>

<style scoped>
.supplier-order-rows,
.supplier-order-rows thead,
.supplier-order-rows tbody { display: block; }
.supplier-order-rows { font-size: var(--font-size-md); line-height: 1.25; }
.supplier-order-rows :deep(.control) { min-height: 2rem; padding-block: 0; }
.supplier-order-rows :deep(.number-field__input) { padding-block: 0; }

.supplier-order-rows__share {
    position: absolute;
    width: 0.0625rem;
    height: 0.0625rem;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}

.supplier-order-rows__head tr { display: grid; grid-template-columns: var(--supplier-order-tracks); column-gap: var(--space-2); }
.supplier-order-rows__head { padding-bottom: var(--space-1); border-bottom: 0.0625rem solid var(--color-border); }
.supplier-order-rows__heading { padding: 0; color: var(--color-muted); font-size: var(--font-size-xs); font-weight: 500; letter-spacing: 0.06em; text-align: left; text-transform: uppercase; }
.supplier-order-rows__heading--quantity { grid-column: 3; }
.supplier-order-rows__heading--received { grid-column: 4; }
.supplier-order-rows__heading--price { grid-column: -3; }
.supplier-order-rows__caption { display: none; }

.supplier-order-rows__line {
    display: grid;
    grid-template-columns: var(--supplier-order-tracks);
    align-items: center;
    column-gap: var(--space-2);
    padding: var(--space-2) 0;
    border-bottom: 0.0625rem solid var(--color-border);
}

.supplier-order-rows__line:last-child { border-bottom: none; }
.supplier-order-rows__line td { position: relative; min-width: 0; padding: 0; }
.supplier-order-rows__check,
.supplier-order-rows__quantity,
.supplier-order-rows__received,
.supplier-order-rows__price,
.supplier-order-rows__remove { grid-row: 1 / span 2; }
.supplier-order-rows__check { grid-column: 1; display: flex; align-items: center; }
.supplier-order-rows__label { grid-area: 1 / 2; color: var(--color-ink); font-weight: 500; overflow-wrap: anywhere; }
.supplier-order-rows__unit-cost { grid-area: 2 / 2; color: var(--color-muted); font-size: var(--font-size-xs); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.supplier-order-rows__quantity { grid-column: 3; }
.supplier-order-rows__received { grid-column: 4; }
.supplier-order-rows__price { grid-column: -3; }
.supplier-order-rows__remove { grid-column: -2; }
.supplier-order-rows__line .supplier-order-rows__error { grid-row: 3; grid-column: 2 / -1; padding-top: var(--space-1); color: var(--color-danger); font-size: var(--font-size-sm); }

@media (max-width: 56rem) {
    .supplier-order-rows .supplier-order-rows__head { display: none; }
    .supplier-order-rows__caption { display: block; margin-bottom: var(--space-1); color: var(--color-muted); font-size: var(--font-size-xs); }
    .supplier-order-rows__line { row-gap: var(--space-2); }
    .supplier-order-rows__label { grid-area: 1 / 2 / 2 / -1; }
    .supplier-order-rows__unit-cost { grid-area: 2 / 2 / 3 / -1; }
    .supplier-order-rows__quantity,
    .supplier-order-rows__received,
    .supplier-order-rows__price { grid-column: 2; }
    .supplier-order-rows__quantity,
    .supplier-order-rows__remove { grid-row: 3; }
    .supplier-order-rows__received { grid-row: 4; }
    .supplier-order-rows__price { grid-row: 5; }
    .supplier-order-rows__line .supplier-order-rows__error { grid-row: 6; }
}
</style>
