<script setup lang="ts">
import { computed } from 'vue';
import { Pencil } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { toCents, type Cents } from '../../../domain/cents.ts';
import type { OrderCharge } from '../../../domain/order.ts';

const emit = defineEmits<{ 'edit-postage': [] }>();

const props = withDefaults(defineProps<{
    costOfGoods: Cents;
    suppliesCost?: Cents;
    charges?: OrderCharge[];
    postage?: Cents;
    postageEditable?: boolean;
    margin: Cents;
}>(), { suppliesCost: toCents(0), charges: () => [], postage: toCents(0), postageEditable: false });

const { t } = useI18n();
const chargesCost = computed(() => props.suppliesCost + props.charges.reduce((sum, charge) => sum + charge.amount, 0));
const paidCharges = computed(() => props.charges.filter((charge) => charge.amount > 0));
</script>

<template>
    <div class="order-margin">
        <dl class="order-margin__rows">
            <div class="order-margin__row"><dt>{{ t('orders.margin.buyingCost') }}</dt><dd>− <MoneyAmount :cents="costOfGoods" /></dd></div>
            <div v-if="chargesCost > 0" class="order-margin__row"><dt>{{ t('orders.margin.suppliesAndCharges') }}</dt><dd>− <MoneyAmount :cents="chargesCost" /></dd></div>
            <div v-for="(charge, index) in paidCharges" :key="`${charge.label}-${index}`" class="order-margin__row order-margin__row--detail"><dt>{{ charge.label }}</dt><dd>− <MoneyAmount :cents="charge.amount" /></dd></div>
            <div v-if="postage > 0 || postageEditable" class="order-margin__row order-margin__row--postage">
                <dt class="order-margin__postage">
                    {{ t('orders.margin.postage') }}
                    <IconButton v-if="postageEditable" :icon="Pencil" :label="t('orders.postage.edit')" @click="emit('edit-postage')" />
                </dt>
                <dd>− <MoneyAmount :cents="postage" /></dd>
            </div>
            <div class="order-margin__row order-margin__row--result"><dt>{{ t('orders.margin.profit') }}</dt><dd><MoneyAmount :cents="margin" signed /></dd></div>
        </dl>
        <p class="order-margin__note">{{ t('orders.margin.note') }}</p>
    </div>
</template>

<style scoped>
.order-margin { display: flex; flex-direction: column; gap: var(--space-2); color: var(--color-muted); }
.order-margin__rows { display: flex; flex-direction: column; gap: var(--space-1); margin: 0; }
.order-margin__row--detail { padding-left: var(--space-4); font-size: var(--font-size-sm); }
.order-margin__note { margin: 0; font-size: var(--font-size-sm); }
.order-margin__row { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
.order-margin__row dt { min-width: 0; overflow-wrap: anywhere; }
.order-margin__row dd { margin: 0 0 0 auto; white-space: nowrap; }
.order-margin__row--postage { flex-wrap: wrap; row-gap: 0; }
.order-margin__postage { display: flex; align-items: center; gap: var(--space-1); }
.order-margin__row--result { color: var(--color-ink); font-weight: 600; }
</style>
