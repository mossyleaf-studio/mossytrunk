<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import MoneyAmount from '../ui/MoneyAmount.vue';
import type { ProductPotential } from '../../../domain/product.ts';

defineProps<{ potential: ProductPotential }>();
const { t } = useI18n();
</script>

<template>
    <dl class="stock-potential">
        <div class="stock-potential__figure">
            <dt>{{ t('stock.potential.units') }}</dt>
            <dd>{{ potential.units }}</dd>
        </div>
        <div class="stock-potential__figure">
            <dt>{{ t('stock.potential.turnover') }}</dt>
            <dd><MoneyAmount :cents="potential.turnover" /></dd>
        </div>
        <div class="stock-potential__figure">
            <dt>{{ t('stock.potential.urssaf') }}</dt>
            <dd>− <MoneyAmount :cents="potential.urssaf" /></dd>
        </div>
        <div class="stock-potential__figure">
            <dt>{{ t('stock.potential.stockCost') }}</dt>
            <dd>− <MoneyAmount :cents="potential.stockCost" /></dd>
        </div>
        <div class="stock-potential__figure stock-potential__figure--result">
            <dt>{{ t('stock.potential.revenue') }}</dt>
            <dd><MoneyAmount :cents="potential.revenue" signed /></dd>
        </div>
    </dl>
</template>

<style scoped>
.stock-potential { display: flex; flex-direction: column; gap: var(--space-1); max-width: 24rem; margin: 0; }
.stock-potential__figure { display: flex; flex-direction: row; justify-content: space-between; }
.stock-potential__figure dt { color: var(--color-text); }
.stock-potential__figure dd { margin: 0; font-variant-numeric: tabular-nums; }
.stock-potential__figure--result { padding-top: var(--space-2); border-top: 0.0625rem solid var(--color-border); }
.stock-potential__figure--result dt,
.stock-potential__figure--result dd { color: var(--color-accent-strong); font-weight: 700; }
</style>
