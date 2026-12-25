<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import ProductAttention from './ProductAttention.vue';
import ProductCostCard from './ProductCostCard.vue';
import ProductDesign from './ProductDesign.vue';
import ProductMovements from './ProductMovements.vue';
import ProductPriceTable from './ProductPriceTable.vue';
import ProductSoldTable from './ProductSoldTable.vue';
import type { Design } from '../../../domain/design.ts';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { ProductDetail, ProductPriceRow } from '../../../domain/product.ts';
import type { DatedPrice, DesignChoice } from '../../../domain/productPayload.ts';
import { mainChannelOf } from '../../../domain/useChannelPrices.ts';

const props = defineProps<{
    detail: ProductDetail;
    channels: SalesChannel[];
    priceRows: ProductPriceRow[];
    designs: Design[];
    savePrice: (format: string | null) => (changeId: string | null | undefined, payload: DatedPrice) => Promise<unknown>;
    forgetPrice: (changeId: string) => Promise<void>;
    submitDesign: (choice: DesignChoice) => Promise<{ designId: string }>;
}>();
const emit = defineEmits<{
    editPrice: [channel: SalesChannel, format: string | null];
    priceSaved: [];
    designed: [designId: string];
    stock: [variant: string | null];
}>();
const { t } = useI18n();

const product = computed(() => props.detail.product);
const supply = computed(() => product.value.kind === 'supply');
const sold = computed(() => (props.detail.unitsSoldEver
    ? t('products.sheet.soldFigures', { count: product.value.unitsSold, year: product.value.salesYear, total: props.detail.unitsSoldEver }, product.value.unitsSold)
    : t('products.sheet.notSold')));

const openPrice = (channel: SalesChannel, format: string | null) => emit('editPrice', channel, format);
const designed = (designId: string) => emit('designed', designId);
</script>

<template>
    <div class="product-concepts">
        <ProductAttention :product="product" />
        <div class="product-concepts__grid">
            <div class="product-concepts__column">
                <ProductSoldTable class="product-concepts__sold" :product="product" @detail="emit('stock', $event)" />
                <BaseCard class="product-concepts__movements" :title="t(supply ? 'products.detail.movements' : 'products.sheet.movements')">
                    <template v-if="!supply" #actions><span class="product-concepts__figures">{{ sold }}</span></template>
                    <ProductMovements :movements="detail.movements" :page-size="10" />
                </BaseCard>
            </div>
            <div class="product-concepts__column">
                <ProductPriceTable
                    v-if="!supply"
                    class="product-concepts__prices"
                    :product="product"
                    :channels="channels"
                    :price-rows="priceRows"
                    :save-price="savePrice"
                    :forget-price="forgetPrice"
                    @edit="openPrice"
                    @price-saved="emit('priceSaved')"
                />
                <ProductCostCard class="product-concepts__cost" :product="product" :price-rows="priceRows" :channel="mainChannelOf(channels)?.name ?? ''" />
                <BaseCard v-if="!supply" class="product-concepts__design" :title="t('products.detail.design')">
                    <ProductDesign :product="product" :design="detail.design" :designs="designs" :submit="submitDesign" @designed="designed" />
                </BaseCard>
            </div>
        </div>
    </div>
</template>

<style scoped>
.product-concepts { display: flex; flex-direction: column; gap: var(--space-5); }
.product-concepts__grid { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: var(--space-5); align-items: start; }
.product-concepts__column { display: flex; flex-direction: column; gap: var(--space-5); min-width: 0; }
.product-concepts__figures { color: var(--color-muted); font-size: var(--font-size-md); }
.product-concepts :deep(.data-table th),
.product-concepts :deep(.data-table td) { padding-inline: var(--space-1); white-space: normal; }
.product-concepts :deep(.data-table tr > :first-child) { padding-left: 0; }
.product-concepts :deep(.data-table tr > :last-child) { padding-right: 0; }
.product-concepts :deep(.data-table .data-table__cell--number),
.product-concepts :deep(.data-table .product-movements__date) { white-space: nowrap; }

@media (max-width: 60rem) {
    .product-concepts__grid { grid-template-columns: minmax(0, 1fr); }
    .product-concepts__column { display: contents; }
    .product-concepts__sold { order: 1; }
    .product-concepts__prices { order: 2; }
    .product-concepts__cost { order: 3; }
    .product-concepts__movements { order: 4; }
    .product-concepts__design { order: 5; }
}
</style>
