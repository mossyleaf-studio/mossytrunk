<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StockBadge from './StockBadge.vue';
import ProductMarginFacts from './ProductMarginFacts.vue';
import ProductPriceFacts from './ProductPriceFacts.vue';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { Product, ProductPriceRow } from '../../../domain/product.ts';
import { mainChannelOf } from '../../../domain/useChannelPrices.ts';

const props = defineProps<{
    product: Product;
    channels: SalesChannel[];
    priceRows: ProductPriceRow[];
    unitsSoldEver: number;
}>();
const emit = defineEmits<{ editPrice: [channel: SalesChannel, format: string | null] }>();
const { t } = useI18n();

const supply = computed(() => props.product.kind === 'supply');
const mainChannel = computed(() => mainChannelOf(props.channels));
const mainPriceLabel = computed(() => (mainChannel.value ? t('products.detail.mainPrice', { channel: mainChannel.value.name }) : t('products.detail.sellingPrice')));

const openPrice = (channel: SalesChannel, format: string | null) => emit('editPrice', channel, format);
</script>

<template>
    <dl class="product-page__facts">
        <div><dt>{{ t('products.detail.reference') }}</dt><dd>{{ product.reference }}</dd></div>
        <div><dt>{{ t('products.detail.category') }}</dt><dd>{{ product.categoryName }}</dd></div>
        <div><dt>{{ t('products.detail.variants') }}</dt><dd>{{ product.variants.join(', ') || t('products.single') }}</dd></div>
        <div v-if="supply"><dt>{{ t('products.form.kind') }}</dt><dd><span :title="t('products.detail.supplyHint')">{{ t('products.detail.supply') }}</span></dd></div>
        <ProductPriceFacts :product="product" :channels="channels" :rows="priceRows" :label="mainPriceLabel" @edit="openPrice" />
        <div>
            <dt>{{ t('products.detail.stockCost') }}</dt>
            <dd>
                <MoneyAmount v-if="product.stockUnitCost > 0" :cents="product.stockUnitCost" />
                <span v-else class="product-page__muted">{{ t('products.detail.neverBought') }}</span>
            </dd>
        </div>
        <ProductMarginFacts :rows="priceRows" />
        <div>
            <dt>{{ t('products.detail.onHand') }}</dt>
            <dd>
                <StockBadge :units="product.onHand" :low="product.lowStock" :negative="product.negativeStock" />
                {{ product.onHand }}
            </dd>
        </div>
        <div v-if="!supply && product.potential.units > 0" :title="t('stock.potential.note')">
            <dt>{{ t('stock.potential.turnover') }}</dt>
            <dd><MoneyAmount :cents="product.potential.turnover" /></dd>
        </div>
        <div v-if="!supply && product.potential.units > 0" :title="t('stock.potential.note')">
            <dt>{{ t('stock.potential.revenue') }}</dt>
            <dd><MoneyAmount :cents="product.potential.revenue" signed /></dd>
        </div>
        <div v-if="!supply"><dt>{{ t('products.detail.sold') }}</dt><dd>{{ t('products.detail.soldIn', { count: product.unitsSold, year: product.salesYear }) }} <span class="product-page__muted">{{ t('products.detail.soldEver', { count: unitsSoldEver }) }}</span></dd></div>
    </dl>
</template>

<style scoped>
.product-page__facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; overflow-wrap: anywhere; }
.product-page__facts :deep(dt) { color: var(--color-muted); font-size: var(--font-size-sm); }
.product-page__facts :deep(dd) { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); margin: 0; font-weight: 600; font-variant-numeric: tabular-nums; }
.product-page__facts :deep(.product-page__muted), .product-page__muted { color: var(--color-muted); font-weight: 400; }
</style>
