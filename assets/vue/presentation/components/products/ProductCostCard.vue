<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import type { Product, ProductPriceRow } from '../../../domain/product.ts';
import { formatRatio } from '../../../i18n/useMoney.ts';

const props = defineProps<{ product: Product; priceRows: ProductPriceRow[]; channel: string }>();
const { t } = useI18n();

const supply = computed(() => props.product.kind === 'supply');
const known = computed(() => props.product.stockUnitCost > 0);
const margins = computed(() => props.priceRows.flatMap((row) => (row.margin === null ? [] : [{ ...row, margin: row.margin }])));
const potential = computed(() => !supply.value && props.product.potential.units > 0);
</script>

<template>
    <BaseCard :title="t(supply ? 'products.sheet.cost' : 'products.sheet.costAndMargin')">
        <dl class="product-cost">
            <div class="product-cost__line">
                <dt>{{ t('products.detail.stockCost') }}</dt>
                <dd>
                    <MoneyAmount v-if="known" :cents="product.stockUnitCost" />
                    <span v-else class="product-cost__unknown">{{ t('products.detail.neverBought') }}</span>
                </dd>
            </div>
            <div v-for="row in margins" :key="row.format ?? ''" class="product-cost__line">
                <dt>{{ row.format ? t('products.sheet.margin', { format: row.format }) : t('products.detail.margin') }}</dt>
                <dd><span class="product-cost__ratio">{{ formatRatio(row.margin, row.price) }}</span> <MoneyAmount :cents="row.margin" /></dd>
            </div>
            <template v-if="potential">
                <div class="product-cost__line product-cost__line--apart">
                    <dt>{{ t('stock.potential.turnover') }}</dt>
                    <dd><MoneyAmount :cents="product.potential.turnover" /></dd>
                </div>
                <div v-if="known" class="product-cost__line">
                    <dt>{{ t('stock.potential.revenue') }}</dt>
                    <dd><MoneyAmount :cents="product.potential.revenue" signed /></dd>
                </div>
            </template>
        </dl>
        <p v-if="margins.length && channel" class="product-cost__note">{{ t('products.sheet.marginsAt', { channel }) }}</p>
        <p v-if="potential" class="product-cost__note">{{ t('stock.potential.note') }}</p>
        <p v-if="!known && !supply" class="product-cost__note">{{ t('products.sheet.marginPending') }}</p>
    </BaseCard>
</template>

<style scoped>
.product-cost { margin: 0; }
.product-cost__line { display: flex; justify-content: space-between; gap: var(--space-3); padding: var(--space-2) 0; border-bottom: 0.0625rem solid var(--color-border); }
.product-cost__line:last-child { border-bottom: none; }
.product-cost__line--apart { margin-top: var(--space-4); }
.product-cost dt { min-width: 0; color: var(--color-muted); overflow-wrap: anywhere; }
.product-cost dd { flex: none; margin: 0; font-weight: 600; text-align: right; font-variant-numeric: tabular-nums; }
.product-cost__ratio { color: var(--color-muted); font-weight: 400; }
.product-cost__unknown { color: var(--color-warning); }
.product-cost__note { margin: var(--space-3) 0 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
