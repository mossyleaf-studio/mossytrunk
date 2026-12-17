<script setup>
import { computed } from 'vue';
import { X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatCents } from '../../composables/useMoney.ts';

const { t } = useI18n();

const props = defineProps({
    indices: { type: Array, required: true },
    groups: { type: Array, required: true },
    prices: { type: Array, required: true },
    unitCosts: { type: Array, required: true },
    currency: { type: String, required: true },
    received: { type: Boolean, default: false },
    errors: { type: Object, required: true },
});
const lines = defineModel('lines', { type: Array, required: true });
const emit = defineEmits(['move', 'remove']);

const NEW_GROUP = '__new__';

const groupOptions = computed(() => [
    { value: '', label: t('purchasing.form.group.none') },
    ...props.groups.map((group) => ({ value: group.id, label: group.name.trim() || t('purchasing.form.group.unnamed') })),
    { value: NEW_GROUP, label: t('purchasing.form.group.new') },
]);

const groupLabel = (index) => groupOptions.value.find((option) => option.value === (lines.value[index].group ?? ''))?.label;
const lineError = (index) => props.errors[`lines[${index}].quantity`] ?? props.errors[`lines[${index}].totalPrice`] ?? props.errors[`lines[${index}].received`];
const isOpen = (index) => Boolean(lines.value[index].group) && lines.value[index].totalPrice === null;
const share = (index) => (isOpen(index) && props.prices[index] !== null ? formatCents(props.prices[index], props.currency) : null);
</script>

<template>
    <table class="supplier-order-rows">
        <thead class="supplier-order-rows__head">
            <tr>
                <th>{{ t('purchasing.form.product') }}</th>
                <th>{{ t('purchasing.form.quantity') }}</th>
                <th v-if="received">{{ t('purchasing.form.received') }}</th>
                <th>{{ t('purchasing.form.totalPrice') }}</th>
                <th>{{ t('purchasing.form.group.label') }}</th>
                <th>{{ t('purchasing.form.unitCost') }}</th>
                <th />
            </tr>
        </thead>
        <tbody>
            <tr v-for="index in indices" :key="`${lines[index].productId}|${lines[index].variant ?? ''}`" :class="['supplier-order-rows__line', { 'supplier-order-rows__line--received': received }]">
                <td class="supplier-order-rows__label">
                    {{ lines[index].label }}
                    <span v-if="lineError(index)" class="supplier-order-rows__error" role="alert">{{ lineError(index) }}</span>
                </td>
                <td><BaseNumberField v-model="lines[index].quantity" :min="1" :label="t('purchasing.form.quantityOf', { label: lines[index].label })" /></td>
                <td v-if="received"><BaseNumberField v-model="lines[index].received" :min="0" :label="t('purchasing.form.receivedOf', { label: lines[index].label })" /></td>
                <td class="supplier-order-rows__price">
                    <BaseMoneyField v-model="lines[index].totalPrice" :currency="currency" :placeholder="isOpen(index) ? t('purchasing.form.group.auto') : undefined" :data-line-price="index" :aria-label="t('purchasing.form.totalPriceOf', { label: lines[index].label })" :aria-describedby="share(index) ? `line-share-${index}` : null" />
                    <small v-if="share(index)" :id="`line-share-${index}`" class="supplier-order-rows__share">{{ t('purchasing.form.group.share', { amount: share(index) }) }}</small>
                </td>
                <td>
                    <BaseSelect :key="groupLabel(index)" :model-value="lines[index].group ?? ''" :options="groupOptions" :data-line-group="index" :title="groupLabel(index)" :aria-label="t('purchasing.form.group.of', { label: lines[index].label })" @update:model-value="emit('move', index, $event)" />
                </td>
                <td class="supplier-order-rows__unit-cost"><span aria-hidden="true">{{ t('purchasing.form.unitCost') }}</span> <MoneyAmount class="supplier-order-rows__unit-amount" :cents="unitCosts[index]" /></td>
                <td><IconButton :icon="X" :label="t('purchasing.form.remove', { label: lines[index].label })" @click="emit('remove', index)" /></td>
            </tr>
        </tbody>
    </table>
</template>

<style scoped>
.supplier-order-rows,
.supplier-order-rows tbody { display: block; }
.supplier-order-rows { font-size: var(--font-size-md); }

.supplier-order-rows__head {
    position: absolute;
    width: 0.0625rem;
    height: 0.0625rem;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}

.supplier-order-rows__line {
    display: grid;
    grid-template-columns: 6.5rem minmax(7.5rem, 1fr) minmax(7rem, 1fr) auto auto;
    align-items: start;
    gap: var(--space-2);
    padding: var(--space-3) 0;
    border-bottom: 0.0625rem solid var(--color-border);
}

.supplier-order-rows__line:last-child { border-bottom: none; }
.supplier-order-rows__line--received { grid-template-columns: 6.5rem 6.5rem minmax(7.5rem, 1fr) minmax(7rem, 1fr) auto auto; }
.supplier-order-rows__line td { min-width: 0; padding: 0; }
.supplier-order-rows__label { grid-column: 1 / -1; color: var(--color-ink); font-weight: 500; overflow-wrap: anywhere; }
.supplier-order-rows__price { display: flex; flex-direction: column; gap: var(--space-1); }
.supplier-order-rows__share { color: var(--color-muted); font-size: var(--font-size-sm); font-variant-numeric: tabular-nums; }
.supplier-order-rows__unit-cost { align-self: center; color: var(--color-muted); text-align: right; font-variant-numeric: tabular-nums; }
.supplier-order-rows__unit-amount { margin-left: var(--space-1); color: var(--color-ink); }
.supplier-order-rows__error { display: block; margin: 0; color: var(--color-danger); font-size: var(--font-size-sm); font-weight: 400; }
</style>
