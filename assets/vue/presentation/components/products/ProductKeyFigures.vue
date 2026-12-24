<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import StockBadge from './StockBadge.vue';
import PriceHistory from './PriceHistory.vue';
import ProductMarginFacts from './ProductMarginFacts.vue';
import ProductPriceFacts from './ProductPriceFacts.vue';
import ProductDesign from './ProductDesign.vue';
import ProductMovements from './ProductMovements.vue';
import StockHistory from './StockHistory.vue';
import type { SalesChannel } from '../../../types/channel.ts';
import type { ProductDetail, ProductPriceRow } from '../../../types/product.ts';
import { mainChannelOf } from '../../../composables/useChannelPrices.ts';

const props = defineProps<{
    detail: ProductDetail;
    channels: SalesChannel[];
    priceRows: ProductPriceRow[];
    designs: unknown[];
    version: number;
    savePrice: (format: string | null) => (changeId: string | null | undefined, payload: Record<string, unknown>) => Promise<unknown>;
    forgetPrice: (changeId: string) => Promise<void>;
    submitDesign: (payload: Record<string, unknown>) => Promise<unknown>;
}>();
const emit = defineEmits<{
    editPrice: [channel: SalesChannel, format: string | null];
    priceSaved: [];
    designed: [designId: string];
}>();
const { t } = useI18n();

const product = computed(() => props.detail.product);
const supply = computed(() => product.value.kind === 'supply');
const mainChannel = computed(() => mainChannelOf(props.channels));
const mainPriceLabel = computed(() => (mainChannel.value ? t('products.detail.mainPrice', { channel: mainChannel.value.name }) : t('products.detail.sellingPrice')));

const openPrice = (channel: SalesChannel, format: string | null) => emit('editPrice', channel, format);
const designed = (designId: string) => emit('designed', designId);
</script>

<template>
    <div class="product-page">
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
            <div v-if="!supply"><dt>{{ t('products.detail.sold') }}</dt><dd>{{ t('products.detail.soldIn', { count: product.unitsSold, year: product.salesYear }) }} <span class="product-page__muted">{{ t('products.detail.soldEver', { count: detail.unitsSoldEver }) }}</span></dd></div>
        </dl>

        <div class="product-page__grid">
            <div class="product-page__main">
                <BaseCard :title="t('products.detail.stock')">
                    <StockHistory :key="version" :product="product" />
                </BaseCard>
                <BaseCard :title="t('products.detail.movements')">
                    <ProductMovements :movements="detail.movements" />
                </BaseCard>
            </div>
            <aside class="product-page__side">
                <BaseCard v-for="row in priceRows" :key="row.format ?? ''" :title="`${mainPriceLabel}${row.suffix}`">
                    <PriceHistory :history="row.history" :save="savePrice(row.format)" :forget="forgetPrice" @saved="emit('priceSaved')" />
                </BaseCard>
                <BaseCard v-if="!supply" :title="t('products.detail.design')">
                    <ProductDesign
                        :product="product"
                        :design="detail.design ?? undefined"
                        :designs="designs"
                        :submit="submitDesign"
                        @designed="designed"
                    />
                </BaseCard>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.product-page { display: flex; flex-direction: column; gap: var(--space-5); }
.product-page__facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; overflow-wrap: anywhere; }
.product-page__facts :deep(dt) { color: var(--color-muted); font-size: var(--font-size-sm); }
.product-page__facts :deep(dd) { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); margin: 0; font-weight: 600; font-variant-numeric: tabular-nums; }
.product-page__facts :deep(.product-page__muted), .product-page__muted { color: var(--color-muted); font-weight: 400; }
.product-page__grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(16rem, 1fr); gap: var(--space-5); align-items: start; }
.product-page__main, .product-page__side { display: flex; flex-direction: column; gap: var(--space-5); }

@media (max-width: 60rem) {
    .product-page__grid { grid-template-columns: minmax(0, 1fr); }
}
</style>
