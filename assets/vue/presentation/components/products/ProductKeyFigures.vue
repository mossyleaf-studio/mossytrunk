<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import PriceHistory from './PriceHistory.vue';
import ProductFacts from './ProductFacts.vue';
import ProductDesign from './ProductDesign.vue';
import ProductMovements from './ProductMovements.vue';
import StockHistory from './StockHistory.vue';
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
    version: number;
    savePrice: (format: string | null) => (changeId: string | null | undefined, payload: DatedPrice) => Promise<unknown>;
    forgetPrice: (changeId: string) => Promise<void>;
    submitDesign: (choice: DesignChoice) => Promise<{ designId: string }>;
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
        <ProductFacts :product="product" :channels="channels" :price-rows="priceRows" :price-label="mainPriceLabel" :units-sold-ever="detail.unitsSoldEver" @edit-price="openPrice" />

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
                        :design="detail.design"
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
.product-page__grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(16rem, 1fr); gap: var(--space-5); align-items: start; }
.product-page__main, .product-page__side { display: flex; flex-direction: column; gap: var(--space-5); }

@media (max-width: 60rem) {
    .product-page__grid { grid-template-columns: minmax(0, 1fr); }
}
</style>
