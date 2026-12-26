<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import DataTable from '../ui/DataTable.vue';
import BaseModal from '../ui/BaseModal.vue';
import PriceHistory from './PriceHistory.vue';
import ProductPriceButton from './ProductPriceButton.vue';
import { unbroken } from '../../composables/unbroken.ts';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { Product, ProductPriceRow } from '../../../domain/product.ts';
import type { DatedPrice } from '../../../domain/productPayload.ts';
import { mainChannelOf, otherChannelsOf } from '../../../domain/useChannelPrices.ts';

const props = defineProps<{
    product: Product;
    channels: SalesChannel[];
    priceRows: ProductPriceRow[];
    savePrice: (format: string | null) => (changeId: string | null | undefined, payload: DatedPrice) => Promise<unknown>;
    forgetPrice: (changeId: string) => Promise<void>;
}>();
const emit = defineEmits<{ edit: [channel: SalesChannel, format: string | null]; priceSaved: [] }>();
const { t } = useI18n();

const main = computed(() => mainChannelOf(props.channels));
const columns = computed(() => [...(main.value ? [main.value] : []), ...otherChannelsOf(props.channels)]);
const formats = computed(() => props.product.formats.length > 0);

const historyOpen = ref(false);
const historyFormat = ref<string | null>(null);
const historyRow = computed(() => props.priceRows.find((row) => row.format === historyFormat.value));
const historyContext = computed(() => t('products.sheet.historyContext', {
    name: [props.product.displayName, historyFormat.value].filter(Boolean).join(' — '),
    channel: main.value?.name ?? '',
}));

function openHistory(format: string | null) {
    historyFormat.value = format;
    historyOpen.value = true;
}

const forward = (channel: SalesChannel, format: string | null) => emit('edit', channel, format);
</script>

<template>
    <BaseCard :title="t('products.sheet.prices')">
        <template v-if="!formats" #actions>
            <BaseButton variant="link" :aria-label="t('products.sheet.historyTitle')" @click="openHistory(null)">{{ t('products.sheet.history') }}</BaseButton>
        </template>
        <DataTable v-if="formats" fit class="product-prices" :items="priceRows">
            <template #head>
                <tr>
                    <th>{{ t('products.sheet.format') }}</th>
                    <th v-for="channel in columns" :key="channel.id" class="data-table__cell--number">
                        <span class="product-prices__channel">{{ channel.name }}</span>
                        <span v-if="channel.main" class="product-prices__main">{{ t('products.sheet.main') }}</span>
                    </th>
                </tr>
            </template>
            <template #default="{ rows }">
                <tr v-for="row in rows" :key="row.format ?? ''">
                    <td>
                        <strong :class="['product-prices__format', { 'product-prices__format--unbroken': unbroken(row.format) }]">{{ row.format }}</strong>
                        <BaseButton variant="link" :aria-label="t('products.sheet.historyFor', { name: row.format })" @click="openHistory(row.format)">{{ t('products.sheet.history') }}</BaseButton>
                    </td>
                    <td v-for="channel in columns" :key="channel.id" class="data-table__cell--number">
                        <ProductPriceButton :product="product" :channel="channel" :format="row.format" :main="main?.name ?? ''" @edit="forward" />
                    </td>
                </tr>
            </template>
        </DataTable>
        <DataTable v-else fit class="product-prices" :items="columns">
            <template #default="{ rows }">
                <tr v-for="channel in rows" :key="channel.id">
                    <td>{{ channel.main ? t('products.sheet.mainInline', { channel: channel.name }) : channel.name }}</td>
                    <td class="data-table__cell--number">
                        <ProductPriceButton :product="product" :channel="channel" :format="null" :main="main?.name ?? ''" @edit="forward" />
                    </td>
                </tr>
            </template>
        </DataTable>

        <BaseModal v-model:open="historyOpen" :title="t('products.sheet.historyTitle')" :context="historyContext">
            <PriceHistory v-if="historyRow" :history="historyRow.history" :save="savePrice(historyRow.format)" :forget="forgetPrice" @saved="emit('priceSaved')" />
        </BaseModal>
    </BaseCard>
</template>

<style scoped>
.product-prices :deep(td) { padding-block: var(--space-2); }
.product-prices__channel { white-space: normal; }
.product-prices__main { display: block; font-weight: 400; }
.product-prices__format { display: block; }
.product-prices__format--unbroken { overflow-wrap: anywhere; }
</style>
