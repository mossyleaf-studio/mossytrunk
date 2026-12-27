<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Plus, Star } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import BackLink from '../components/ui/BackLink.vue';
import ChannelCostForm from '../components/channels/ChannelCostForm.vue';
import ChannelCosts from '../components/channels/ChannelCosts.vue';
import ChannelBatchPriceForm from '../components/channels/ChannelBatchPriceForm.vue';
import ChannelPriceForm from '../components/channels/ChannelPriceForm.vue';
import ChannelPrices from '../components/channels/ChannelPrices.vue';
import ChannelSupplies from '../components/channels/ChannelSupplies.vue';
import SalesChannelForm from '../components/channels/SalesChannelForm.vue';
import type { ChannelCost } from '../../domain/channel.ts';
import type { ChannelCostPayload, ChannelPayload } from '../../domain/channelPayload.ts';
import type { ProductChoice } from '../../domain/product.ts';
import { mainChannelOf } from '../../domain/useChannelPrices.ts';
import { leaveAfterSave } from '../../application/useNavigation.ts';
import { firstError } from '../../application/loadErrors.ts';
import { listUrl, queryText } from '../../application/useQueryState.ts';
import { useProductChoices } from '../../application/useProductChoices.ts';
import { useProductWrites } from '../../application/useProductWrites.ts';
import { useSalesChannel } from '../../application/useSalesChannel.ts';
import { useSalesChannels } from '../../application/useSalesChannels.ts';
import { useServices } from '../../application/useServices.ts';
import { useMutation } from '../../application/useMutation.ts';
import { useSaved } from '../../application/useSaved.ts';
import { normalize } from '../composables/useSearch.ts';

const props = defineProps<{ channelId: string }>();

const { t } = useI18n();
const salesChannels = useSalesChannels();
const { channel, loadError: channelError, load: loadOne, offerSupplies, addCost, reviseCost, removeCost } = useSalesChannel();
const { run } = useMutation({ reload: () => loadChannel() });
const done = useSaved({ reload: () => loadChannel() });
const services = useServices();
const { activeArticles, activeSupplies, loadError: productsError, load: loadProducts } = useProductChoices();
const { batchUpdate, setChannelPrice } = useProductWrites();

const failure = firstError(channelError, salesChannels.loadError, productsError);
const search = queryText('q', '');
const editOpen = ref(false);
const batchOpen = ref(false);
const pricing = ref<ProductChoice | null>(null);
const priceOpen = ref(false);
const pricingFormat = ref<string | null>(null);

const savePrice = async (price: number | null, custom: boolean) => {
    if (pricing.value) await setChannelPrice(pricing.value.id, props.channelId, { price, custom, format: pricingFormat.value });
};

function openPrice(product: ProductChoice, format: string | null) {
    pricing.value = product;
    pricingFormat.value = format;
    priceOpen.value = true;
}

const main = computed(() => mainChannelOf(salesChannels.channels.value));
const shownProducts = computed(() => {
    const needle = normalize(search.value.trim());
    return activeArticles.value.filter((product) => needle === '' || normalize(`${product.displayName} ${product.reference}`).includes(needle));
});

const submitChannel = (payload: ChannelPayload) => salesChannels.update(props.channelId, payload);
const loadChannel = () => loadOne(props.channelId);

async function onSaved(name: string) {
    editOpen.value = false;
    await done(t('channels.updated', { name }), () => Promise.all([loadChannel(), salesChannels.load()]));
}

async function onRemoved() {
    if (channel.value && await useMutation().run(() => salesChannels.remove(props.channelId), t('channels.removed', { name: channel.value?.name ?? '' }))) leaveAfterSave(listUrl('/channels'));
}

const editingCost = ref<ChannelCost>();
const costOpen = ref(false);

function openCost(cost?: ChannelCost) {
    editingCost.value = cost;
    costOpen.value = true;
}

const saveCost = (payload: ChannelCostPayload) => (editingCost.value ? reviseCost(props.channelId, editingCost.value.id, payload) : addCost(props.channelId, payload));

async function onCostSaved(label: string) {
    costOpen.value = false;
    await done(t(editingCost.value ? 'channels.costs.updated' : 'channels.costs.added', { label }));
}

async function onCostRemoved(cost: ChannelCost) {
    await run(() => removeCost(props.channelId, cost.id), t('channels.costs.removed', { label: cost.label }));
}

async function onSuppliesChanged(supplyIds: string[]) {
    await run(() => offerSupplies(props.channelId, supplyIds), t('channels.supplies.saved'));
}

async function onPriceSaved(name: string) {
    priceOpen.value = false;
    await done(t('channels.prices.saved', { name }), loadProducts);
}

async function onBatchSaved(count: number) {
    batchOpen.value = false;
    await done(t('channels.prices.batchSaved', count), loadProducts);
}

const reload = () => Promise.all([loadChannel(), salesChannels.load(), loadProducts(), services.load()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="channel?.name ?? t('channels.detail.fallbackTitle')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/channels')">{{ t('channels.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="channel">
                <ConfirmButton
                    v-if="!channel.main"
                    destructive
                    variant="delete"
                    :label="t('channels.remove', { name: channel.name })"
                    :confirm-label="t('channels.removeConfirm')"
                    :message="t('channels.removeMessage')"
                    @confirm="onRemoved"
                />
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
            </template>
        </template>

        <div v-if="channel && main" class="channel-page">
            <dl class="channel-page__facts">
                <div>
                    <dt>{{ t('channels.detail.kind') }}</dt>
                    <dd>
                        {{ t(`channels.kinds.${channel.kind}`) }}
                        <StatusBadge v-if="channel.main" tone="success" :icon="Star" :title="t('channels.mainHint')">{{ t('channels.main') }}</StatusBadge>
                    </dd>
                </div>
                <div><dt>{{ t('channels.detail.service') }}</dt><dd>{{ channel.serviceLabel ?? t('common.none') }}</dd></div>
            </dl>

            <BaseCard :title="t('channels.costs.title')">
                <template v-if="channel.costs.length" #actions>
                    <BaseButton variant="secondary" @click="openCost()"><Plus size="1rem" aria-hidden="true" /> {{ t('channels.costs.add') }}</BaseButton>
                </template>
                <p class="channel-page__intro">{{ t('channels.costs.intro') }}</p>
                <ChannelCosts :costs="channel.costs" @add="openCost()" @edit="openCost" @remove="onCostRemoved" />
            </BaseCard>

            <BaseCard :title="t('channels.supplies.title')">
                <p class="channel-page__intro">{{ t('channels.supplies.intro') }}</p>
                <ChannelSupplies :supplies="activeSupplies" :offered="channel.supplies" @change="onSuppliesChanged" />
            </BaseCard>

            <BaseCard :title="t('channels.prices.title')">
                <template #actions>
                    <BaseButton variant="secondary" :disabled="shownProducts.length === 0" @click="batchOpen = true">{{ t('channels.prices.batch') }}</BaseButton>
                </template>
                <p class="channel-page__intro">{{ channel.main ? t('channels.prices.mainIntro') : t('channels.prices.intro', { main: main.name }) }}</p>
                <input v-model="search" class="control control--compact channel-page__search" type="search" :placeholder="t('channels.prices.search')" :aria-label="t('channels.prices.search')">
                <ChannelPrices :channel="channel" :main="main" :products="shownProducts" @edit="openPrice" />
            </BaseCard>
        </div>

        <BaseModal v-model:open="editOpen" :context="channel?.name" :title="t('channels.editTitle')">
            <SalesChannelForm
                v-if="editOpen && channel"
                :channel="channel"
                :services="services.services.value"
                :submit="submitChannel"
                @saved="onSaved"
                @cancel="editOpen = false"
            />
        </BaseModal>
        <BaseModal v-model:open="costOpen" :context="channel?.name" :title="editingCost ? t('channels.costs.editTitle') : t('channels.costs.add')">
            <ChannelCostForm v-if="costOpen" :key="editingCost?.id ?? 'new'" :cost="editingCost" :submit="saveCost" @saved="onCostSaved" @cancel="costOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="priceOpen" size="sm" :context="[pricing?.displayName, pricingFormat].filter(Boolean).join(' — ')" :title="t('channels.prices.editTitle', { channel: channel?.name ?? '' })">
            <ChannelPriceForm
                v-if="priceOpen && pricing && channel && main"
                :key="`${pricing.id}|${pricingFormat ?? ''}`"
                :product="pricing"
                :format="pricingFormat"
                :channel="channel"
                :main="main"
                :submit="savePrice"
                @saved="onPriceSaved"
                @cancel="priceOpen = false"
            />
        </BaseModal>
        <BaseModal v-model:open="batchOpen" size="lg" :context="channel?.name" :title="t('channels.prices.batchTitle')">
            <ChannelBatchPriceForm
                v-if="batchOpen && channel"
                :channel="channel"
                :channels="salesChannels.channels.value"
                :products="shownProducts"
                :submit="batchUpdate"
                @saved="onBatchSaved"
                @cancel="batchOpen = false"
            />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.channel-page { display: flex; flex-direction: column; gap: var(--space-5); }
.channel-page__facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.channel-page__facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.channel-page__facts dd { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); margin: 0; font-weight: 600; }
.channel-page__intro { margin: 0 0 var(--space-4); color: var(--color-muted); font-size: var(--font-size-md); }

.channel-page__search { width: 100%; max-width: 20rem; margin-bottom: var(--space-4); }
</style>
