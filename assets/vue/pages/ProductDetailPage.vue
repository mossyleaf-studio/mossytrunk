<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Pencil } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import FormModal from '../components/ui/FormModal.vue';
import IconButton from '../components/ui/IconButton.vue';
import MoneyAmount from '../components/ui/MoneyAmount.vue';
import BackLink from '../components/ui/BackLink.vue';
import StockBadge from '../components/products/StockBadge.vue';
import ChannelPriceForm from '../components/channels/ChannelPriceForm.vue';
import PriceHistory from '../components/products/PriceHistory.vue';
import ProductDesign from '../components/products/ProductDesign.vue';
import ProductForm from '../components/products/ProductForm.vue';
import ProductMovements from '../components/products/ProductMovements.vue';
import RestockForm from '../components/products/RestockForm.vue';
import StockHistory from '../components/products/StockHistory.vue';
import type { SalesChannel } from '../types/channel.ts';
import type { ProductDetail } from '../types/product.ts';
import { useDesignBoard, useFormats } from '../composables/useDesigns.ts';
import { formatRatio } from '../composables/useMoney.ts';
import { leaveAfterSave } from '../composables/useNavigation.ts';
import { firstError } from '../composables/loadErrors.ts';
import { listUrl } from '../composables/useQueryState.ts';
import { useProductCrud } from '../composables/useProductCrud.ts';
import { useProductDesign } from '../composables/useProductDesign.ts';
import { useProductPrices } from '../composables/useProductPrices.ts';
import { useCategories } from '../composables/useCategories.ts';
import { useSalesChannels } from '../composables/useSalesChannels.ts';
import { mainChannelOf, otherChannelsOf, ownPriceOn, priceOn } from '../composables/useChannelPrices.ts';
import { useStock } from '../composables/useStock.ts';
import { useMutation } from '../composables/useMutation.ts';
import { useSaved } from '../composables/useSaved.ts';

const props = defineProps<{ productId: string }>();

const { loadOne, update } = useProductCrud();
const { designProduct } = useProductDesign();
const { savePrice, forgetPrice } = useProductPrices();
const { restock } = useStock();
const { formats, loadError: formatsError, load: loadFormats } = useFormats();
const { board, loadError: boardError, load: loadBoard } = useDesignBoard();
const { load: loadCategories } = useCategories();
const { channels, loadError: channelsError, load: loadChannels, setPrice } = useSalesChannels();
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const announced = useSaved();
const { t } = useI18n();

const detail = ref<ProductDetail | null>(null);
const detailError = ref<Error | null>(null);
const failure = firstError(detailError, formatsError, boardError, channelsError);
const version = ref(0);
const editOpen = ref(false);
const productSummary = ref('');
const restockOpen = ref(false);
const pricingChannel = ref<SalesChannel>();
const channelPriceOpen = ref(false);

function openChannelPrice(channel: SalesChannel) {
    pricingChannel.value = channel;
    channelPriceOpen.value = true;
}
const mainChannel = computed(() => mainChannelOf(channels.value));
const mainPriceLabel = computed(() => (mainChannel.value ? t('products.detail.mainPrice', { channel: mainChannel.value.name }) : t('products.detail.sellingPrice')));

const product = computed(() => detail.value?.product ?? null);
const supply = computed(() => product.value?.kind === 'supply');
const margin = computed(() => (product.value && !supply.value && product.value.stockUnitCost > 0 ? product.value.sellingPrice - product.value.stockUnitCost : null));
const designs = computed(() => [...(board.value?.collections.flatMap((c) => c.designs) ?? []), ...(board.value?.standalone ?? [])]);

async function load() {
    await loadOne(props.productId, detail, detailError);
    version.value += 1;
}

async function onSaved(name: string) {
    editOpen.value = false;
    await done(t('products.toast.updated', { name }));
}

const submitChannelPrice = (price: number | null, custom: boolean) => (pricingChannel.value ? setPrice(props.productId, pricingChannel.value.id, price, custom) : Promise.resolve());

const saveHistoryPrice = (changeId: string | null | undefined, payload: Record<string, unknown>) => savePrice(props.productId, changeId, payload);
const submitDesign = (payload: Record<string, unknown>) => designProduct(props.productId, payload);
const submitProduct = (payload: Record<string, unknown>) => update(props.productId, payload);

async function onChannelPriceSaved(name: string) {
    channelPriceOpen.value = false;
    await done(t('channels.prices.saved', { name }));
}

async function onRestocked({ quantity }: { quantity: number }) {
    restockOpen.value = false;
    await done(t('products.toast.restocked', quantity));
}

async function onPriceSaved() {
    await done(t('products.toast.priceSaved'));
}

async function onPriceForgotten(changeId: string) {
    await run(() => forgetPrice(props.productId, changeId), t('products.toast.priceForgotten'));
}

function onDesigned(designId: string) {
    announced(t('products.toast.designed'));
    leaveAfterSave(`/designs/${designId}`);
}

async function loadDesignChoices() {
    if (product.value && !supply.value && !detail.value?.design) await Promise.all([loadFormats(), loadBoard()]);
}

const reload = () => Promise.all([load().then(loadDesignChoices), loadCategories(), loadChannels()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="product?.displayName ?? t('products.detail.fallbackTitle')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/products')">{{ t('products.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="product">
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <BaseButton @click="restockOpen = true">{{ t('products.detail.restock') }}</BaseButton>
            </template>
        </template>

        <div v-if="product && detail" class="product-page">
            <dl class="product-page__facts">
                <div><dt>{{ t('products.detail.reference') }}</dt><dd>{{ product.reference }}</dd></div>
                <div><dt>{{ t('products.detail.category') }}</dt><dd>{{ product.categoryName }}</dd></div>
                <div><dt>{{ t('products.detail.variants') }}</dt><dd>{{ product.variants.join(', ') || t('products.single') }}</dd></div>
                <div v-if="supply"><dt>{{ t('products.form.kind') }}</dt><dd><span :title="t('products.detail.supplyHint')">{{ t('products.detail.supply') }}</span></dd></div>
                <div v-if="!supply"><dt>{{ mainPriceLabel }}</dt><dd><MoneyAmount :cents="product.sellingPrice" /></dd></div>
                <div v-for="channel in supply ? [] : otherChannelsOf(channels)" :key="channel.id">
                    <dt>{{ t('products.form.channelPrice', { channel: channel.name }) }}</dt>
                    <dd>
                        <MoneyAmount :cents="priceOn(product, channel)" />
                        <span v-if="ownPriceOn(product, channel) === null" class="product-page__muted"> · {{ t('products.list.followsSellingPrice', { channel: mainChannel?.name ?? '' }) }}</span>
                        <IconButton :icon="Pencil" :label="t('products.detail.editChannelPrice', { channel: channel.name })" @click="openChannelPrice(channel)" />
                    </dd>
                </div>
                <div>
                    <dt>{{ t('products.detail.stockCost') }}</dt>
                    <dd>
                        <MoneyAmount v-if="product.stockUnitCost > 0" :cents="product.stockUnitCost" />
                        <span v-else class="product-page__muted">{{ t('products.detail.neverBought') }}</span>
                    </dd>
                </div>
                <div v-if="!supply">
                    <dt>{{ t('products.detail.margin') }}</dt>
                    <dd v-if="margin !== null"><MoneyAmount :cents="margin" /> <span class="product-page__muted">{{ formatRatio(margin, product.sellingPrice) }}</span></dd>
                    <dd v-else class="product-page__muted">—</dd>
                </div>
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
                    <BaseCard v-if="!supply" :title="mainPriceLabel">
                        <PriceHistory :history="detail.priceHistory" :save="saveHistoryPrice" :forget="onPriceForgotten" @saved="onPriceSaved" />
                    </BaseCard>
                    <BaseCard v-if="!supply" :title="t('products.detail.design')">
                        <ProductDesign
                            :product="product"
                            :design="detail.design ?? undefined"
                            :formats="formats"
                            :designs="designs"
                            :submit="submitDesign"
                            @designed="onDesigned"
                        />
                    </BaseCard>
                </aside>
            </div>
        </div>

        <FormModal v-model:open="editOpen" size="lg" :context="productSummary" :title="t('products.page.editTitle')">
            <ProductForm v-if="product" v-model:summary="productSummary" :product="product" :channels="channels" :submit="submitProduct" @saved="onSaved" @cancel="editOpen = false" />
        </FormModal>
        <FormModal v-model:open="channelPriceOpen" size="sm" :context="product?.displayName" :title="t('channels.prices.editTitle', { channel: pricingChannel?.name ?? '' })">
            <ChannelPriceForm
                v-if="channelPriceOpen && product && pricingChannel && mainChannel"
                :key="pricingChannel.id"
                :product="product"
                :channel="pricingChannel"
                :main="mainChannel"
                :submit="submitChannelPrice"
                @saved="onChannelPriceSaved"
                @cancel="channelPriceOpen = false"
            />
        </FormModal>
        <FormModal v-model:open="restockOpen" :context="product?.displayName" :title="t('products.page.restockTitle')">
            <RestockForm v-if="product" :product="product" :submit="restock" @saved="onRestocked" @cancel="restockOpen = false" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.product-page { display: flex; flex-direction: column; gap: var(--space-5); }
.product-page__facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.product-page__facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.product-page__facts dd { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); margin: 0; font-weight: 600; font-variant-numeric: tabular-nums; }
.product-page__muted { color: var(--color-muted); font-weight: 400; }
.product-page__grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(16rem, 1fr); gap: var(--space-5); align-items: start; }
.product-page__main, .product-page__side { display: flex; flex-direction: column; gap: var(--space-5); }

@media (max-width: 60rem) {
    .product-page__grid { grid-template-columns: minmax(0, 1fr); }
}
</style>
