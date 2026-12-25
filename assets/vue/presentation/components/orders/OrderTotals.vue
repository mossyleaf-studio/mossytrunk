<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { X } from '@lucide/vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { toCents, type Cents } from '../../../domain/cents.ts';
import type { OrderDiscount } from '../../../domain/order.ts';

withDefaults(defineProps<{
    subtotal: Cents;
    discounts: OrderDiscount[];
    shipping?: Cents;
    total: Cents;
    linkRules?: boolean;
    withdrawable?: boolean;
}>(), { shipping: toCents(0), linkRules: false, withdrawable: false });
const emit = defineEmits<{ withdraw: [discount: OrderDiscount] }>();

const { t } = useI18n();
</script>

<template>
    <div class="order-totals">
        <dl class="order-totals__rows">
            <div class="order-totals__row">
                <dt>{{ t('orders.totals.subtotal') }}</dt>
                <dd><MoneyAmount :cents="subtotal" /></dd>
            </div>
            <TransitionGroup name="drop">
                <div v-for="(discount, index) in discounts" :key="`${discount.label}-${index}`" class="order-totals__row order-totals__row--discount">
                    <dt>
                        <a v-if="linkRules && discount.ruleId" :href="`/discounts?rule=${discount.ruleId}`" class="order-totals__rule">{{ discount.label }}</a>
                        <template v-else-if="discount.amount < 0">{{ t('orders.totals.surcharge', { label: discount.label }) }}</template>
                        <template v-else>{{ discount.label }}</template>
                    </dt>
                    <dd class="order-totals__amount">
                        {{ discount.amount < 0 ? '+' : '−' }} <MoneyAmount :cents="Math.abs(discount.amount)" />
                        <IconButton v-if="withdrawable && discount.manual" :icon="X" :label="t('orders.discounts.withdraw', { label: discount.label })" @click="emit('withdraw', discount)" />
                    </dd>
                </div>
            </TransitionGroup>
            <div v-if="shipping > 0" class="order-totals__row">
                <dt>{{ t('orders.totals.shipping') }}</dt>
                <dd><MoneyAmount :cents="shipping" /></dd>
            </div>
        </dl>
        <div v-if="$slots['add']" class="order-totals__add"><slot name="add" /></div>
        <dl class="order-totals__rows">
            <div class="order-totals__row order-totals__row--total">
                <dt>{{ t('orders.totals.total') }}</dt>
                <dd><MoneyAmount :cents="total" data-test="order-total" /></dd>
            </div>
        </dl>
    </div>
</template>

<style scoped>
.order-totals { display: flex; flex-direction: column; gap: var(--space-1); }
.order-totals__rows { display: flex; flex-direction: column; gap: var(--space-1); margin: 0; }
.order-totals__row { display: flex; justify-content: space-between; gap: var(--space-3); min-width: 0; overflow-wrap: anywhere; }
.order-totals__row dd { margin: 0; }
.order-totals__amount { display: inline-flex; flex: none; align-items: center; gap: var(--space-1); }
.order-totals__row--discount { color: var(--color-success); }
.order-totals__rule { color: inherit; text-decoration: underline; text-underline-offset: 0.175rem; }
.order-totals__rule:hover { text-decoration-thickness: 0.125rem; }
.order-totals__row--total {
    margin-top: var(--space-1);
    padding-top: var(--space-2);
    border-top: 0.0625rem solid var(--color-border);
    font-size: var(--font-size-lg);
    font-weight: 600;
}
</style>
