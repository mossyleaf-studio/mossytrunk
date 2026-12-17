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
    title: { type: String, required: true },
    priceError: { type: String, default: null },
});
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
    <section class="supplier-order-group" :aria-labelledby="`group-title-${id}`">
        <header class="supplier-order-group__head">
            <h3 :id="`group-title-${id}`" class="supplier-order-group__title">{{ title }}</h3>
            <div class="supplier-order-group__price">
                <span class="supplier-order-group__label">{{ t('purchasing.form.group.price') }}</span>
                <BaseMoneyField v-model="price" :currency="currency" :data-group-price="id" :aria-label="t('purchasing.form.group.price')" />
            </div>
            <IconButton :icon="Ungroup" :label="t('purchasing.form.group.ungroup', { group: title })" @click="emit('ungroup')" />
        </header>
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
    padding: var(--space-3);
    border: 0.125rem solid var(--color-accent);
    border-radius: var(--radius);
}

.supplier-order-group__head {
    display: flex;
    align-items: flex-end;
    gap: var(--space-2);
    padding-bottom: var(--space-2);
}

.supplier-order-group__title { flex: 1; margin: 0; color: var(--color-accent-strong); font-size: var(--font-size-md); font-weight: 600; }
.supplier-order-group__price { display: flex; flex: 0 0 8.5rem; flex-direction: column; gap: var(--space-1); min-width: 0; }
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
