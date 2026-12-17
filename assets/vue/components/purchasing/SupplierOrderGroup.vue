<script setup>
import { computed } from 'vue';
import { Check, Info, TriangleAlert, Ungroup } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import FieldError from '../ui/FieldError.vue';
import IconButton from '../ui/IconButton.vue';
import { formatCents } from '../../composables/useMoney.ts';

const { t } = useI18n();

const props = defineProps({
    id: { type: String, required: true },
    balance: { type: Object, required: true },
    currency: { type: String, required: true },
    nameError: { type: String, default: null },
    priceError: { type: String, default: null },
});
const name = defineModel('name', { type: String, required: true });
const price = defineModel('price', { type: Number, default: null });
const emit = defineEmits(['ungroup']);

const STATUSES = { empty: [Info, 'empty'], balanced: [Check, 'balanced'], missing: [TriangleAlert, 'missing'], over: [TriangleAlert, 'over'] };

const status = computed(() => {
    const { state, sum, gap } = props.balance;
    const money = (cents) => formatCents(cents, props.currency);
    const [icon, key] = STATUSES[state];
    return { icon, state, text: t(`purchasing.form.group.${key}`, { total: money(price.value ?? 0), sum: money(sum), gap: money(Math.abs(gap)) }) };
});
</script>

<template>
    <section class="supplier-order-group">
        <header class="supplier-order-group__head">
            <label class="supplier-order-group__field supplier-order-group__field--name">
                <span class="supplier-order-group__label">{{ t('purchasing.form.group.name') }}</span>
                <input :id="`group-name-${id}`" v-model="name" type="text" maxlength="100" required autocomplete="off" class="control" :aria-invalid="nameError ? 'true' : null">
            </label>
            <div class="supplier-order-group__field supplier-order-group__field--price">
                <span class="supplier-order-group__label">{{ t('purchasing.form.group.price') }}</span>
                <BaseMoneyField v-model="price" :currency="currency" :aria-label="t('purchasing.form.group.price')" />
            </div>
            <IconButton :icon="Ungroup" :label="t('purchasing.form.group.ungroup', { name })" @click="emit('ungroup')" />
        </header>
        <FieldError v-if="nameError" class="supplier-order-group__error">{{ nameError }}</FieldError>
        <FieldError v-if="priceError" class="supplier-order-group__error">{{ priceError }}</FieldError>
        <slot />
        <p :class="['supplier-order-group__status', `supplier-order-group__status--${status.state}`]" aria-live="polite">
            <component :is="status.icon" size="1rem" aria-hidden="true" />
            <span>{{ status.text }}</span>
        </p>
    </section>
</template>

<style scoped>
.supplier-order-group {
    padding: 0 var(--space-3) var(--space-2);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
}

.supplier-order-group__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: var(--space-2);
    margin: 0 calc(-1 * var(--space-3));
    padding: var(--space-3);
    border-radius: var(--radius) var(--radius) 0 0;
    background: var(--color-bg);
}

.supplier-order-group__field { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.supplier-order-group__field--name { flex: 1 1 10rem; }
.supplier-order-group__field--price { flex: 0 0 8.5rem; }
.supplier-order-group__label { color: var(--color-muted); font-size: var(--font-size-sm); }
.supplier-order-group__error { margin-top: var(--space-2); }

.supplier-order-group__status {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    margin: 0;
    padding-top: var(--space-2);
    color: var(--color-ink);
    font-size: var(--font-size-md);
    font-variant-numeric: tabular-nums;
}

.supplier-order-group__status svg { flex-shrink: 0; }
.supplier-order-group__status--empty { color: var(--color-muted); }
.supplier-order-group__status--balanced svg { color: var(--color-success); }
.supplier-order-group__status--missing svg { color: var(--color-warning); }
.supplier-order-group__status--over { color: var(--color-danger); }
</style>
