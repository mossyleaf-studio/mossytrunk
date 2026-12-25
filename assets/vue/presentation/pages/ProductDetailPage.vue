<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import BackLink from '../components/ui/BackLink.vue';
import ChannelPriceForm from '../components/channels/ChannelPriceForm.vue';
import ProductByConcept from '../components/products/ProductByConcept.vue';
import ProductForm from '../components/products/ProductForm.vue';
import ProductIdentity from '../components/products/ProductIdentity.vue';
import ProductKeyFigures from '../components/products/ProductKeyFigures.vue';
import VariantStockModal from '../components/products/VariantStockModal.vue';
import RestockForm from '../components/products/RestockForm.vue';
import type { SalesChannel } from '../../domain/channel.ts';
import { designsOf } from '../../domain/design.ts';
import type { DatedPrice, DesignChoice, ProductPayload } from '../../domain/productPayload.ts';
import { useProduct } from '../../application/useProduct.ts';
import { useProductWrites } from '../../application/useProductWrites.ts';
import { useProductPagePreference } from '../../application/useProductPagePreference.ts';
import { useDesignBoard } from '../../application/useDesignBoard.ts';
import { leaveAfterSave } from '../../application/useNavigation.ts';
import { firstError } from '../../application/loadErrors.ts';
import { listUrl } from '../../application/useQueryState.ts';
import { useCategories } from '../../application/useCategories.ts';
import { useCategoryWrites } from '../../application/useCategoryWrites.ts';
import { useSalesChannels } from '../../application/useSalesChannels.ts';
import { mainChannelOf } from '../../domain/useChannelPrices.ts';
import { useStockWrites } from '../../application/useStockWrites.ts';
import { useMutation } from '../../application/useMutation.ts';
import { useSaved } from '../../application/useSaved.ts';

const props = defineProps<{ productId: string }>();

const { detail, priceRows, loadError: detailError, load: loadDetail, update, design, savePrice, forgetPrice } = useProduct();
const { restock } = useStockWrites();
const { board, loadError: boardError, load: loadBoard } = useDesignBoard();
const { categories, load: loadCategories } = useCategories();
const { create: createCategory } = useCategoryWrites();
const { channels, loadError: channelsError, load: loadChannels } = useSalesChannels();
const { setChannelPrice } = useProductWrites();
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const announced = useSaved();
const { t } = useI18n();

const failure = firstError(detailError, boardError, channelsError);
const version = ref(0);
const redesigned = useProductPagePreference().saved;
const stockOpen = ref(false);
const stockVariant = ref<string | null>(null);
const restockVariant = ref<string>();
const editOpen = ref(false);
const productSummary = ref('');
const restockOpen = ref(false);
const pricingChannel = ref<SalesChannel>();
const channelPriceOpen = ref(false);

const pricingFormat = ref<string | null>(null);

function openChannelPrice(channel: SalesChannel, format: string | null) {
    pricingChannel.value = channel;
    pricingFormat.value = format;
    channelPriceOpen.value = true;
}
function openStock(variant: string | null) {
    stockVariant.value = variant;
    stockOpen.value = true;
}

function openRestock(variant: string | null = null) {
    restockVariant.value = variant ?? undefined;
    restockOpen.value = true;
}

const mainChannel = computed(() => mainChannelOf(channels.value));

const product = computed(() => detail.value?.product ?? null);
const supply = computed(() => product.value?.kind === 'supply');
const designs = computed(() => designsOf(board.value));

async function load() {
    await loadDetail(props.productId);
    version.value += 1;
}

async function onSaved(name: string) {
    editOpen.value = false;
    await done(t('products.toast.updated', { name }));
}

const submitChannelPrice = (price: number | null, custom: boolean) => (pricingChannel.value ? setChannelPrice(props.productId, pricingChannel.value.id, { price, custom, format: pricingFormat.value }) : Promise.resolve());

const saveHistoryPrice = (format: string | null) => (changeId: string | null | undefined, payload: DatedPrice) => savePrice(props.productId, changeId, { ...payload, format });
const submitDesign = (choice: DesignChoice) => design(props.productId, choice);
const submitProduct = (payload: ProductPayload) => update(props.productId, payload);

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
    if (product.value && !supply.value && !detail.value?.design) await loadBoard();
}

const reload = () => Promise.all([load().then(loadDesignChoices), loadCategories(), loadChannels()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="product?.displayName ?? t('products.detail.fallbackTitle')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/products')">{{ t('products.detail.back') }}</BackLink></template>
        <template v-if="redesigned && product" #meta><ProductIdentity :product="product" /></template>
        <template #actions>
            <template v-if="product">
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <BaseButton @click="openRestock()">{{ t('products.detail.restock') }}</BaseButton>
            </template>
        </template>

        <template v-if="product && detail">
            <ProductByConcept
                v-if="redesigned"
                :detail="detail"
                :channels="channels"
                :price-rows="priceRows"
                :designs="designs"
                :save-price="saveHistoryPrice"
                :forget-price="onPriceForgotten"
                :submit-design="submitDesign"
                @edit-price="openChannelPrice"
                @price-saved="onPriceSaved"
                @designed="onDesigned"
                @stock="openStock"
            />
            <ProductKeyFigures
                v-else
                :detail="detail"
                :channels="channels"
                :price-rows="priceRows"
                :designs="designs"
                :version="version"
                :save-price="saveHistoryPrice"
                :forget-price="onPriceForgotten"
                :submit-design="submitDesign"
                @edit-price="openChannelPrice"
                @price-saved="onPriceSaved"
                @designed="onDesigned"
            />
        </template>

        <VariantStockModal v-if="redesigned" v-model:open="stockOpen" :product="product" :variant="stockVariant" :version="version" @restock="openRestock" />
        <BaseModal v-model:open="editOpen" size="lg" :context="productSummary" :title="t('products.page.editTitle')">
            <ProductForm v-if="product" v-model:summary="productSummary" :product="product" :categories="categories" :reload-categories="loadCategories" :create-category="createCategory" :channels="channels" :submit="submitProduct" @saved="onSaved" @cancel="editOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="channelPriceOpen" size="sm" :context="[product?.displayName, pricingFormat].filter(Boolean).join(' — ')" :title="t('channels.prices.editTitle', { channel: pricingChannel?.name ?? '' })">
            <ChannelPriceForm
                v-if="channelPriceOpen && product && pricingChannel && mainChannel"
                :key="`${pricingChannel.id}|${pricingFormat ?? ''}`"
                :product="product"
                :format="pricingFormat"
                :channel="pricingChannel"
                :main="mainChannel"
                :submit="submitChannelPrice"
                @saved="onChannelPriceSaved"
                @cancel="channelPriceOpen = false"
            />
        </BaseModal>
        <BaseModal v-model:open="restockOpen" stacked :context="product?.displayName" :title="t('products.page.restockTitle')">
            <RestockForm v-if="product" :product="product" v-bind="restockVariant === undefined ? {} : { variant: restockVariant }" :submit="restock" @saved="onRestocked" @cancel="restockOpen = false" />
        </BaseModal>
    </AppLayout>
</template>
