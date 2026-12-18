<script setup>
import { computed } from 'vue';
import { Pencil } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatCents } from '../../composables/useMoney.ts';

const emit = defineEmits(['edit-postage']);

const props = defineProps({
    costOfGoods: { type: Number, required: true },
    suppliesCost: { type: Number, default: 0 },
    charges: { type: Array, default: () => [] },
    postage: { type: Number, default: 0 },
    postageEditable: { type: Boolean, default: false },
    margin: { type: Number, required: true },
});

const { t } = useI18n();
const chargesCost = computed(() => props.suppliesCost + props.charges.reduce((sum, charge) => sum + charge.amount, 0));
const chargesDetail = computed(() => props.charges.map((charge) => `${charge.label} ${formatCents(charge.amount)}`).join(', '));
</script>

<template>
    <dl class="order-margin">
        <div class="order-margin__row"><dt>{{ t('orders.margin.buyingCost') }}</dt><dd>− <MoneyAmount :cents="costOfGoods" /></dd></div>
        <div v-if="chargesCost > 0" class="order-margin__row" :title="chargesDetail || null"><dt>{{ t('orders.margin.suppliesAndCharges') }}</dt><dd>− <MoneyAmount :cents="chargesCost" /></dd></div>
        <div v-if="postage > 0 || postageEditable" class="order-margin__row">
            <dt class="order-margin__postage">
                {{ t('orders.margin.postage') }}
                <IconButton v-if="postageEditable" :icon="Pencil" :label="t('orders.postage.edit')" @click="emit('edit-postage')" />
            </dt>
            <dd>− <MoneyAmount :cents="postage" /></dd>
        </div>
        <div class="order-margin__row order-margin__row--result"><dt :title="t('orders.margin.note')">{{ t('orders.margin.profit') }}</dt><dd><MoneyAmount :cents="margin" signed /></dd></div>
    </dl>
</template>

<style scoped>
.order-margin { display: flex; flex-direction: column; gap: var(--space-1); margin: 0; color: var(--color-muted); }
.order-margin__row { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
.order-margin__row dd { margin: 0; }
.order-margin__postage { display: flex; align-items: center; gap: var(--space-1); }
.order-margin__row--result { color: var(--color-ink); font-weight: 600; }
</style>
