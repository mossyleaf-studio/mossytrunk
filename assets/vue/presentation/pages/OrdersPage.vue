<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RefreshCw } from '@lucide/vue';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import LoadFailure from '../components/ui/LoadFailure.vue';
import FilterTags from '../components/ui/FilterTags.vue';
import SelectionBar from '../components/ui/SelectionBar.vue';
import OrderForm from '../components/orders/OrderForm.vue';
import OrderFilters from '../components/orders/OrderFilters.vue';
import OrderList from '../components/orders/OrderList.vue';
import SupplyForm from '../components/orders/SupplyForm.vue';
import ImportProblem from '../components/import/ImportProblem.vue';
import ExternalItemsNotice from '../components/import/ExternalItemsNotice.vue';
import { formatCents } from '../../i18n/useMoney.ts';
import { useServices } from '../../application/useServices.ts';
import { useEvents } from '../../application/useEvents.ts';
import { useOrderSearch } from '../composables/useOrderSearch.ts';
import { useOrders } from '../../application/useOrders.ts';
import { sumOrders } from '../../domain/orderTotals.ts';
import { useListChange } from '../../application/useListChange.ts';
import { useOrderSelection } from '../../application/useOrderSelection.ts';
import { useOrdersSync } from '../../application/useOrdersSync.ts';
import { useDiscountRules } from '../../application/useDiscountRules.ts';
import { useProductChoices } from '../../application/useProductChoices.ts';
import { useSalesChannels } from '../../application/useSalesChannels.ts';
import type { PlacedOrder } from '../../domain/order.ts';
import type { SuppliesPayload } from '../../domain/orderPayload.ts';
import { supplyBlockerLabel } from '../composables/orderWording.ts';
import { useSaved } from '../../application/useSaved.ts';
import { useMutation } from '../../application/useMutation.ts';
import { firstError } from '../../application/loadErrors.ts';

const { orders, loadError, eventFilter, load, place, removeSelected, addSupplies, recomputeCharges, fillMissingCosts, missingCosts } = useOrders();
const { channels, loadError: channelsError, load: loadChannels } = useSalesChannels();
const listError = firstError(loadError, channelsError);
const reloadList = () => Promise.all([load(), loadChannels()]);
const { search, unassigned, channel, unassignedCount, visible, filtering, channelOptions, channelTags, removeChannel, reset } = useOrderSearch(orders, channels);
const { articles: products, loadError: productsError, load: loadProducts } = useProductChoices();
const { events, loadError: eventsError, load: loadEvents } = useEvents();
const { rules: discountRules, loadError: rulesError, load: loadDiscountRules } = useDiscountRules();
const formError = firstError(productsError, eventsError, rulesError);
const reloadForm = () => Promise.all([loadProducts(), loadEvents(), loadDiscountRules()]);
const services = useServices();
const { t } = useI18n();
const { run, busy: filling } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { importers, readyImporters, syncing, sync } = useOrdersSync(services, [load, loadProducts]);
const servicesToLink = computed(() => importers.value.flatMap((importer) => {
    const count = importer.service.connection?.itemsToLink;
    return count ? [{ label: importer.service.label, count }] : [];
}));
const listChange = useListChange();
const { settling, change, added } = listChange;
const { checkedIds, checkedChannel, checkedTotals, hiddenCount, supplyBlocker, clear: clearChecked, deleteChecked, recomputeChecked } = useOrderSelection({
    orders,
    visible,
    channels,
    clearOn: [eventFilter],
    run,
    removeSelected,
    recomputeCharges,
    listChange,
});
const supplyBlockerText = computed(() => supplyBlockerLabel(supplyBlocker.value, checkedChannel.value?.name));
const shownTotal = computed(() => sumOrders(visible.value).total);
const countLabel = computed(() => t('orders.list.count', visible.value.length));
const totalLabel = computed(() => formatCents(shownTotal.value));
const resultLabel = computed(() => t('orders.list.dayCount', visible.value.length));
const selectionSummary = computed(() => {
    const summary = t('orders.selection.summary', {
        count: checkedIds.value.length,
        total: formatCents(checkedTotals.value.total),
        profit: formatCents(checkedTotals.value.profit),
    }, checkedIds.value.length);
    return hiddenCount.value > 0 ? `${summary}, ${t('orders.selection.hidden', hiddenCount.value)}` : summary;
});
const deleteMessage = computed(() => [
    hiddenCount.value > 0 ? t('orders.selection.hiddenWarning', hiddenCount.value) : '',
    t('orders.selection.deleteMessage', checkedIds.value.length),
].filter(Boolean).join(' '));
const formOpen = ref(false);
const lastPlacedId = ref<string>();
const supplyOpen = ref(false);

async function fillCosts() {
    const { filled } = await fillMissingCosts();
    if (filled === 0) throw new Error(t('orders.page.noCostToFill'));
    return filled;
}

const onFillCosts = () => run(fillCosts, (filled) => t('orders.page.costsFilled', filled));

const submitSupplies = (payload: SuppliesPayload) => addSupplies(checkedIds.value, payload);

async function onSuppliesAdded(count: number) {
    supplyOpen.value = false;
    clearChecked();
    await done(t('orders.supplies.addedTo', count));
}

async function onPlaced(order: PlacedOrder) {
    lastPlacedId.value = order.id;
    await added(order.id, () => done(t('orders.page.placed', { reference: order.reference })));
}

watch(eventFilter, () => load());
onMounted(async () => {
    await Promise.all([load(), loadProducts(), loadEvents(), services.load(), loadChannels(), loadDiscountRules()]);
});
</script>

<template>
    <AppLayout :title="t('orders.page.title')">
        <template #actions>
            <BaseButton v-if="readyImporters.length" variant="secondary" :loading="syncing" @click="sync">
                <RefreshCw size="1rem" aria-hidden="true" /> {{ t('orders.page.sync') }}
            </BaseButton>
            <BaseButton v-if="missingCosts" variant="secondary" :loading="filling" @click="onFillCosts">{{ t('orders.page.fillCosts') }}</BaseButton>
            <BaseButton @click="formOpen = true">{{ t('orders.page.new') }}</BaseButton>
        </template>

        <template v-for="importer in importers" :key="importer.service.key">
            <Transition name="drop">
                <ImportProblem v-if="importer.problem.value" class="orders-page__problem" :problem="importer.problem.value" @dismiss="importer.dismiss" />
            </Transition>
        </template>
        <ExternalItemsNotice v-if="servicesToLink.length" class="orders-page__problem" :services="servicesToLink" />

        <BaseCard>
            <OrderFilters
                v-model:search="search"
                v-model:unassigned="unassigned"
                v-model:channel="channel"
                v-model:event="eventFilter"
                :unassigned-count="unassignedCount"
                :channel-options="channelOptions"
                :events="events"
                :count="countLabel"
                :total="totalLabel"
                :result-label="resultLabel"
            />
            <FilterTags :tags="channelTags" @remove="removeChannel" @clear="channel = []" />
            <OrderList v-model:checked-ids="checkedIds" :orders="visible" :filtered="filtering" :highlight-id="lastPlacedId" :change="change" :error="listError" @retry="reloadList" @reset="reset" />
            <SelectionBar :open="checkedIds.length > 0 && !settling" :summary="selectionSummary" @clear="clearChecked">
                <BaseButton variant="secondary" @click="recomputeChecked">{{ t('orders.selection.recompute') }}</BaseButton>
                <BaseButton variant="secondary" :disabled="supplyBlocker !== null" :title="supplyBlockerText ?? undefined" @click="supplyOpen = true">{{ t('orders.selection.addSupply') }}</BaseButton>
                <ConfirmButton
                    variant="danger"
                    destructive
                    :label="t('orders.selection.delete')"
                    :title="t('orders.selection.confirmDelete', checkedIds.length)"
                    :confirm-label="t('orders.selection.deleteConfirm', checkedIds.length)"
                    :message="deleteMessage"
                    @confirm="deleteChecked"
                />
            </SelectionBar>
        </BaseCard>

        <BaseModal v-model:open="supplyOpen" size="md" :context="t('orders.selection.count', checkedIds.length)" :title="t('orders.supplies.add')">
            <SupplyForm
                v-if="supplyOpen && checkedChannel"
                :supplies="checkedChannel.supplies"
                :intro="t('orders.supplies.intro', { channel: checkedChannel.name, count: checkedIds.length }, checkedIds.length)"
                :submit="submitSupplies"
                @saved="onSuppliesAdded"
                @cancel="supplyOpen = false"
            />
        </BaseModal>
        <BaseModal v-model:open="formOpen" :title="t('orders.page.new')" variant="large">
            <LoadFailure v-if="formError" class="orders-page__problem" :error="formError" @retry="reloadForm" />
            <OrderForm :products="products" :discount-rules="discountRules" :channels="channels" :events="events" :submit="place" @placed="onPlaced" @cancel="formOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.orders-page__problem { margin-bottom: var(--space-4); }
</style>
