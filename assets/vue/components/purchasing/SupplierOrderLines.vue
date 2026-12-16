<script setup>
import { X } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';

const { t } = useI18n();

defineProps({
    currency: { type: String, required: true },
    received: { type: Boolean, default: false },
    errors: { type: Object, required: true },
    unitCosts: { type: Array, required: true },
    subtotal: { type: Number, required: true },
});
const lines = defineModel({ type: Array, required: true });

const lineError = (errors, index) => errors[`lines[${index}].quantity`] ?? errors[`lines[${index}].totalPrice`] ?? errors[`lines[${index}].received`];
</script>

<template>
    <table v-if="lines.length" class="supplier-order-lines">
        <thead class="supplier-order-lines__head">
            <tr>
                <th>{{ t('purchasing.form.product') }}</th>
                <th>{{ t('purchasing.form.quantity') }}</th>
                <th v-if="received">{{ t('purchasing.form.received') }}</th>
                <th>{{ t('purchasing.form.totalPrice') }}</th>
                <th>{{ t('purchasing.form.unitCost') }}</th>
                <th />
            </tr>
        </thead>
        <tbody>
            <tr v-for="(line, index) in lines" :key="`${line.productId}|${line.variant ?? ''}`" :class="['supplier-order-lines__line', { 'supplier-order-lines__line--received': received }]">
                <td class="supplier-order-lines__label">
                    {{ line.label }}
                    <span v-if="lineError(errors, index)" class="supplier-order-lines__error" role="alert">{{ lineError(errors, index) }}</span>
                </td>
                <td><BaseNumberField v-model="line.quantity" :min="1" :label="t('purchasing.form.quantityOf', { label: line.label })" /></td>
                <td v-if="received"><BaseNumberField v-model="line.received" :min="0" :label="t('purchasing.form.receivedOf', { label: line.label })" /></td>
                <td><BaseMoneyField v-model="line.totalPrice" :currency="currency" :aria-label="t('purchasing.form.totalPriceOf', { label: line.label })" /></td>
                <td class="supplier-order-lines__unit-cost"><span aria-hidden="true">{{ t('purchasing.form.unitCost') }}</span> <MoneyAmount class="supplier-order-lines__unit-amount" :cents="unitCosts[index]" /></td>
                <td><IconButton :icon="X" :label="t('purchasing.form.remove', { label: line.label })" @click="lines.splice(index, 1)" /></td>
            </tr>
        </tbody>
        <tfoot>
            <tr class="supplier-order-lines__subtotal">
                <td>{{ t('purchasing.form.products') }}</td>
                <td><MoneyAmount :cents="subtotal" :currency="currency" /></td>
            </tr>
        </tfoot>
    </table>
    <p v-if="errors.lines" class="supplier-order-lines__error" role="alert">{{ errors.lines }}</p>
</template>

<style scoped>
.supplier-order-lines,
.supplier-order-lines tbody,
.supplier-order-lines tfoot { display: block; }
.supplier-order-lines { font-size: var(--font-size-md); }

.supplier-order-lines__head {
    position: absolute;
    width: 0.0625rem;
    height: 0.0625rem;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}

.supplier-order-lines__line {
    display: grid;
    grid-template-columns: 7rem 7.5rem minmax(0, 1fr) auto;
    align-items: center;
    gap: var(--space-2);
    padding: var(--space-3) 0;
    border-bottom: 0.0625rem solid var(--color-border);
}

.supplier-order-lines__line--received { grid-template-columns: 7rem 7rem 7.5rem minmax(0, 1fr) auto; }
.supplier-order-lines__line td { padding: 0; }
.supplier-order-lines__label { grid-column: 1 / -1; color: var(--color-ink); font-weight: 500; }

.supplier-order-lines__unit-cost { color: var(--color-muted); text-align: right; font-variant-numeric: tabular-nums; }
.supplier-order-lines__unit-amount { margin-left: var(--space-1); color: var(--color-ink); }

.supplier-order-lines__subtotal {
    display: flex;
    justify-content: space-between;
    padding: var(--space-2) 0;
    color: var(--color-muted);
    font-variant-numeric: tabular-nums;
}

.supplier-order-lines__subtotal td { padding: 0; }
.supplier-order-lines__error { display: block; margin: 0; color: var(--color-danger); font-size: var(--font-size-sm); }
</style>
