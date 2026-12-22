<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Ban, Pencil, Plus, Undo2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import FormModal from '../components/ui/FormModal.vue';
import IconButton from '../components/ui/IconButton.vue';
import NoteForm from '../components/orders/NoteForm.vue';
import GrantDiscountForm from '../components/orders/GrantDiscountForm.vue';
import IdentifyLineForm from '../components/orders/IdentifyLineForm.vue';
import MergeOrderForm from '../components/orders/MergeOrderForm.vue';
import SplitLineForm from '../components/orders/SplitLineForm.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import OrderLines from '../components/orders/OrderLines.vue';
import OrderTotals from '../components/orders/OrderTotals.vue';
import OrderMargin from '../components/orders/OrderMargin.vue';
import PostageForm from '../components/orders/PostageForm.vue';
import OrderSourceLine from '../components/orders/OrderSourceLine.vue';
import OrderSupplies from '../components/orders/OrderSupplies.vue';
import SupplyForm from '../components/orders/SupplyForm.vue';
import PaymentMethod from '../components/orders/PaymentMethod.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import BackLink from '../components/ui/BackLink.vue';
import { formatCents } from '../composables/useMoney.ts';
import type { OrderDiscount, OrderLine, OrderSupply } from '../types/order.ts';
import { useOrder } from '../composables/useOrders.ts';
import { useProducts } from '../composables/useProducts.ts';
import { manualRulesOn, useDiscountRules } from '../composables/useDiscountRules.ts';
import { useSalesChannels } from '../composables/useSalesChannels.ts';
import { useModalTarget } from '../composables/useModalTarget.ts';
import { useMutation } from '../composables/useMutation.ts';
import { useSaved } from '../composables/useSaved.ts';
import { formatDate, formatDateTime } from '../composables/useDate.ts';
import { leaveAfterSave } from '../composables/useNavigation.ts';
import { firstError } from '../composables/loadErrors.ts';
import { listUrl } from '../composables/useQueryState.ts';

const props = defineProps<{ orderId: string }>();

const { t } = useI18n();
const { order, loadError: orderError, load, remove, refund, identifyLine, markLineOutsideCatalogue, splitLine, mergeWith, candidates, addSupply, removeSupply, stamp, annotate, grantDiscount, withdrawDiscount } = useOrder(props.orderId);
const { rules: discountRules, loadError: rulesError, load: loadDiscountRules } = useDiscountRules();
const { channels, loadError: channelsError, load: loadChannels } = useSalesChannels();
const { articles: products, loadError: productsError, load: loadProducts } = useProducts();
const failure = firstError(orderError, rulesError, channelsError, productsError);
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const postageOpen = ref(false);
const noteOpen = ref(false);
const supplyOpen = ref(false);
const mergeOpen = ref(false);
const discountOpen = ref(false);
const { target: identifying, open: identifyOpen } = useModalTarget<OrderLine>();
const { target: splitting, open: splitOpen } = useModalTarget<OrderLine>();
const offeredDiscounts = computed(() => (order.value ? manualRulesOn(discountRules.value, order.value.placedAt.slice(0, 10))
    .filter((rule) => !order.value?.discounts.some((discount) => discount.manual && discount.ruleId === rule.id)) : []));
const unitCount = computed(() => order.value?.lines.reduce((count, line) => count + line.quantity, 0) ?? 0);
const channelSupplies = computed(() => channels.value.find((channel) => channel.id === order.value?.channelId)?.supplies ?? []);

async function onPostageSaved() {
    postageOpen.value = false;
    await done(t('orders.postage.saved'));
}

async function onNoteSaved() {
    noteOpen.value = false;
    await done(t('orders.note.saved'));
}

async function onSupplyAdded() {
    supplyOpen.value = false;
    await done(t('orders.supplies.added'));
}

const onSupplyRemoved = ({ id, label }: OrderSupply) => run(() => removeSupply(id), t('orders.supplies.removed', { label }));
const onMarkedOutsideCatalogue = ({ id, label }: OrderLine) => run(() => markLineOutsideCatalogue(id), t('orders.lines.markedOutsideCatalogue', { label }));

async function onDiscountGranted(name: string) {
    discountOpen.value = false;
    await done(t('orders.discounts.granted', { name }));
}

async function onDiscountWithdrawn({ ruleId, label }: OrderDiscount) {
    if (ruleId !== null) await run(() => withdrawDiscount(ruleId), t('orders.discounts.withdrawn', { name: label }));
}

async function onMerged(other: { reference: string }) {
    mergeOpen.value = false;
    await done(t('orders.merge.done', { reference: other.reference }));
}

async function onIdentified(name: string) {
    identifying.value = null;
    await done(t('orders.identify.saved', { name }));
}

async function onSplit() {
    splitting.value = null;
    await done(t('orders.split.saved'));
}

const refundConsequence = computed(() => {
    if (!order.value) return '';
    const items = order.value.lines.reduce((count, line) => count + (line.productId ? line.quantity : 0), 0);
    const amount = formatCents(order.value.total);
    return items ? t('orders.detail.refundConsequence', { amount, count: items }, items) : t('orders.detail.refundConsequenceNone', { amount });
});

async function onRefund() {
    await run(refund, t('orders.detail.refunded'));
}

async function onDelete() {
    await remove();
    leaveAfterSave(listUrl('/orders'));
}

const submitSplit = (payload: Record<string, unknown>) => (splitting.value ? splitLine(splitting.value.id, payload) : Promise.resolve());
const submitIdentify = (payload: Record<string, unknown>) => (identifying.value ? identifyLine(identifying.value.id, payload) : Promise.resolve());
const reload = () => Promise.all([load(), loadProducts(), loadChannels(), loadDiscountRules()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="order ? t('orders.detail.title', { reference: order.reference }) : t('orders.detail.titleFallback')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/orders')">{{ t('orders.detail.back') }}</BackLink></template>
        <template #actions>
            <ConfirmButton
                v-if="order"
                destructive
                variant="delete"
                :label="t('orders.detail.delete')"
                :title="t('orders.detail.deleteTitle', { reference: order.reference })"
                :message="t('orders.detail.deleteMessage')"
                @confirm="onDelete"
            />
            <BaseButton v-if="order && !order.refundedAt" variant="secondary" @click="mergeOpen = true">{{ t('orders.merge.open') }}</BaseButton>
            <ConfirmButton
                v-if="order && !order.refundedAt"
                :label="t('orders.detail.refund')"
                :title="t('orders.detail.refundTitle', { reference: order.reference })"
                :consequence="refundConsequence"
                :message="t('orders.detail.refundMessage')"
                :confirm-label="t('orders.detail.refundConfirm', { amount: formatCents(order.total) })"
                variant="secondary"
                @confirm="onRefund"
            />
        </template>
        <template v-if="order" #meta>
            <StatusBadge v-if="order.refundedAt" tone="danger" :icon="order.cancelled ? Ban : Undo2">{{ t(order.cancelled ? 'orders.detail.cancelledOn' : 'orders.detail.refundedOn', { date: formatDate(order.refundedAt) }) }}</StatusBadge>
                {{ formatDateTime(order.placedAt) }} ·
                <OrderSourceLine :order="order" />
                <template v-if="order.paymentMethod"> · <PaymentMethod :method="order.paymentMethod" /></template>
                <template v-if="order.importedSales.length"> · {{ t('orders.detail.externalReferences', { source: order.sourceLabel, references: order.importedSales.map((sale) => sale.reference).join(', ') }) }}</template>
        </template>

        <div v-if="order" class="order-detail-page">
            <div class="order-detail-page__grid">
                <div class="order-detail-page__main">
                    <BaseCard :title="t('orders.detail.items')">
                        <template #actions>
                            <span class="order-detail-page__meta">{{ t('orders.detail.articleCount', order.lines.length) }} · {{ t('orders.detail.unitCount', unitCount) }}</span>
                        </template>
                        <OrderLines :lines="order.lines" :identifiable="!order.refundedAt" @identify="identifying = $event" @split="splitting = $event" @mark-outside-catalogue="onMarkedOutsideCatalogue" />
                    </BaseCard>
                    <BaseCard :title="t('orders.supplies.title')">
                        <template #actions>
                            <span v-if="order.suppliesCost > 0" class="order-detail-page__meta">{{ t('orders.supplies.cost', { amount: formatCents(order.suppliesCost) }) }}</span>
                            <BaseButton v-if="!order.refundedAt && channelSupplies.length" variant="ghost" :aria-label="t('orders.supplies.add')" @click="supplyOpen = true"><Plus size="1rem" aria-hidden="true" /> {{ t('orders.supplies.addShort') }}</BaseButton>
                        </template>
                        <OrderSupplies :supplies="order.supplies" :removable="!order.refundedAt" @remove="onSupplyRemoved" />
                        <p v-if="!order.channelId" class="order-detail-page__hint">{{ t('orders.supplies.noChannel') }}</p>
                        <p v-else-if="!channelSupplies.length" class="order-detail-page__hint">
                            <a :href="`/channels/${order.channelId}`">{{ t('orders.supplies.noneOnChannel', { channel: order.channelName }) }}</a>
                        </p>
                    </BaseCard>
                </div>
                <div class="order-detail-page__side">
                    <BaseCard class="order-detail-page__summary" :aria-label="t('orders.detail.summary')">
                        <OrderTotals
                            :subtotal="order.subtotal"
                            :discounts="order.discounts"
                            :shipping="order.shipping"
                            :total="order.total"
                            link-rules
                            :withdrawable="!order.refundedAt"
                            @withdraw="onDiscountWithdrawn"
                        >
                            <template v-if="!order.refundedAt && offeredDiscounts.length" #add>
                                <BaseButton variant="ghost" @click="discountOpen = true"><Plus size="1rem" aria-hidden="true" /> {{ t('orders.discounts.add') }}</BaseButton>
                            </template>
                        </OrderTotals>
                        <OrderMargin
                            :cost-of-goods="order.costOfGoods"
                            :supplies-cost="order.suppliesCost"
                            :charges="order.charges"
                            :postage="order.postage"
                            :postage-editable="order.channelId !== null"
                            :margin="order.margin"
                            @edit-postage="postageOpen = true"
                        />
                    </BaseCard>
                    <BaseCard v-if="order.note" :title="t('orders.note.title')">
                        <template #actions>
                            <IconButton :icon="Pencil" :label="t('orders.note.edit')" @click="noteOpen = true" />
                        </template>
                        <p class="order-detail-page__note">{{ order.note }}</p>
                    </BaseCard>
                    <BaseButton v-else variant="ghost" class="order-detail-page__comment" @click="noteOpen = true"><Plus size="1rem" aria-hidden="true" /> {{ t('orders.note.add') }}</BaseButton>
                </div>
            </div>
        </div>

        <FormModal v-model:open="postageOpen" size="sm" :context="order?.reference" :title="t('orders.postage.title')">
            <PostageForm v-if="postageOpen && order" :postage="order.postage" :submit="stamp" @saved="onPostageSaved" @cancel="postageOpen = false" />
        </FormModal>
        <FormModal v-model:open="noteOpen" size="sm" :context="order?.reference" :title="t('orders.note.title')">
            <NoteForm v-if="noteOpen && order" :note="order.note ?? undefined" :submit="annotate" @saved="onNoteSaved" @cancel="noteOpen = false" />
        </FormModal>
        <FormModal v-model:open="supplyOpen" size="md" :context="order?.reference" :title="t('orders.supplies.add')">
            <SupplyForm v-if="supplyOpen" :supplies="channelSupplies" :submit="addSupply" @saved="onSupplyAdded" @cancel="supplyOpen = false" />
        </FormModal>
        <FormModal v-model:open="discountOpen" size="sm" :context="order?.reference" :title="t('orders.discounts.add')">
            <GrantDiscountForm v-if="discountOpen" :rules="offeredDiscounts" :submit="grantDiscount" @saved="onDiscountGranted" @cancel="discountOpen = false" />
        </FormModal>
        <FormModal v-model:open="mergeOpen" size="md" :context="order?.reference" :title="t('orders.merge.title')">
            <MergeOrderForm v-if="mergeOpen && order" :order="order" :candidates="candidates" :submit="mergeWith" @merged="onMerged" @cancel="mergeOpen = false" />
        </FormModal>
        <FormModal v-model:open="splitOpen" size="md" :context="order?.reference" :title="t('orders.split.title')">
            <SplitLineForm v-if="splitting" :line="splitting" :others="order?.lines.filter((line) => line.productId === null && !line.outsideCatalogue && line.id !== splitting?.id) ?? []" :products="products" :submit="submitSplit" @saved="onSplit" @cancel="splitting = null" />
        </FormModal>
        <FormModal v-model:open="identifyOpen" size="sm" :context="order?.reference" :title="t('orders.identify.title')">
            <IdentifyLineForm v-if="identifying" :line="identifying" :products="products" :submit="submitIdentify" @saved="onIdentified" @cancel="identifying = null" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.order-detail-page { display: flex; flex-direction: column; gap: var(--space-4); }
.order-detail-page__grid { display: grid; grid-template-columns: minmax(0, 1fr) 20rem; gap: var(--space-4); align-items: start; }
.order-detail-page__hint { margin: var(--space-2) 0 0; color: var(--color-muted); font-size: var(--font-size-md); }
.order-detail-page__note { margin: 0; white-space: pre-line; overflow-wrap: anywhere; font-style: italic; }
.order-detail-page__main, .order-detail-page__side, .order-detail-page__summary { display: flex; flex-direction: column; gap: var(--space-4); }
.order-detail-page__meta { color: var(--color-muted); font-size: var(--font-size-md); }
.order-detail-page__comment { align-self: flex-start; }

@media (max-width: 56.25rem) { .order-detail-page__grid { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 40rem) { .order-detail-page__meta { display: none; } }
</style>
