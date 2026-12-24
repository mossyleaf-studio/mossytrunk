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
import type { ProductDetail } from '../../domain/product.ts';
import { useDesignBoard } from '../../composables/useDesigns.ts';
import { leaveAfterSave } from '../../composables/useNavigation.ts';
import { firstError } from '../../composables/loadErrors.ts';
import { listUrl } from '../../composables/useQueryState.ts';
import { useProductCrud } from '../../infrastructure/useProductCrud.ts';
import { useProductDesign } from '../../infrastructure/useProductDesign.ts';
import { useProductPrices } from '../../infrastructure/useProductPrices.ts';
import { useCategories } from '../../composables/useCategories.ts';
import { useSalesChannels } from '../../composables/useSalesChannels.ts';
import { mainChannelOf, priceOn } from '../../domain/useChannelPrices.ts';
import { sameVariant } from '../../domain/variantLabel.ts';
import { useStock } from '../../composables/useStock.ts';
import { useMutation } from '../../composables/useMutation.ts';
import { useSaved } from '../../composables/useSaved.ts';
import { useSession } from '../../infrastructure/useSession.ts';

const props = defineProps<{ productId: string }>();

const { loadOne, update } = useProductCrud();
const { designProduct } = useProductDesign();
const { savePrice, forgetPrice } = useProductPrices();
const { restock } = useStock();
const { board, loadError: boardError, load: loadBoard } = useDesignBoard();
const { load: loadCategories } = useCategories();
const { channels, loadError: channelsError, load: loadChannels, setPrice } = useSalesChannels();
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const announced = useSaved();
const { t } = useI18n();

const detail = ref<ProductDetail | null>(null);
const detailError = ref<Error | null>(null);
const failure = firstError(detailError, boardError, channelsError);
const version = ref(0);
const redesigned = useSession()?.newProductPage ?? false;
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
const priceRows = computed(() => {
    const shown = product.value;
    if (!shown || supply.value) return [];
    return (shown.formats.length ? shown.formats.map((format) => format.name) : [null]).map((format) => {
        const price = priceOn(shown, null, format);
        return {
            format,
            suffix: format ? ` — ${format}` : '',
            price,
            margin: shown.stockUnitCost > 0 ? price - shown.stockUnitCost : null,
            history: (detail.value?.priceHistory ?? []).filter((change) => sameVariant(change.format ?? '', format ?? '')),
        };
    });
});
const designs = computed(() => [...(board.value?.collections.flatMap((c) => c.designs) ?? []), ...(board.value?.standalone ?? [])]);

async function load() {
    await loadOne(props.productId, detail, detailError);
    version.value += 1;
}

async function onSaved(name: string) {
    editOpen.value = false;
    await done(t('products.toast.updated', { name }));
}

const submitChannelPrice = (price: number | null, custom: boolean) => (pricingChannel.value ? setPrice(props.productId, pricingChannel.value.id, price, custom, pricingFormat.value) : Promise.resolve());

const saveHistoryPrice = (format: string | null) => (changeId: string | null | undefined, payload: Record<string, unknown>) => savePrice(props.productId, changeId, { ...payload, format });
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
            <ProductForm v-if="product" v-model:summary="productSummary" :product="product" :channels="channels" :submit="submitProduct" @saved="onSaved" @cancel="editOpen = false" />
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
            <RestockForm v-if="product" :product="product" :variant="restockVariant" :submit="restock" @saved="onRestocked" @cancel="restockOpen = false" />
        </BaseModal>
    </AppLayout>
</template>
