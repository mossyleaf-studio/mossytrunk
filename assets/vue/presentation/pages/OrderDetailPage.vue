<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Ban, Undo2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import NoteForm from '../components/orders/NoteForm.vue';
import OrderNote from '../components/orders/OrderNote.vue';
import MergeOrderForm from '../components/orders/MergeOrderForm.vue';
import OrderArticlesCard from '../components/orders/OrderArticlesCard.vue';
import OrderSuppliesCard from '../components/orders/OrderSuppliesCard.vue';
import OrderSummaryCard from '../components/orders/OrderSummaryCard.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import OrderSourceLine from '../components/orders/OrderSourceLine.vue';
import PaymentMethod from '../components/orders/PaymentMethod.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import BackLink from '../components/ui/BackLink.vue';
import Notice from '../components/ui/Notice.vue';
import { formatCents } from '../../i18n/useMoney.ts';
import type { NotePayload } from '../../domain/orderPayload.ts';
import { useOrder } from '../../application/useOrder.ts';
import { useOrderWrites } from '../../application/useOrderWrites.ts';
import { useProducts } from '../../application/useProducts.ts';
import { useDiscountRules } from '../../application/useDiscountRules.ts';
import { useSalesChannels } from '../../application/useSalesChannels.ts';
import { useMutation } from '../../application/useMutation.ts';
import { useSaved } from '../../application/useSaved.ts';
import { formatDate, formatDateTime } from '../../i18n/useDate.ts';
import { leaveAfterSave } from '../../application/useNavigation.ts';
import { firstError } from '../../application/loadErrors.ts';
import { listUrl } from '../../application/useQueryState.ts';
import { refundConsequenceOf } from '../composables/orderWording.ts';

const props = defineProps<{ orderId: string }>();

const { t } = useI18n();
const { order, loadError: orderError, load: loadOrder } = useOrder();
const { remove, refund, mergeWith, candidates, annotate } = useOrderWrites();
const { rules: discountRules, loadError: rulesError, load: loadDiscountRules } = useDiscountRules();
const { channels, loadError: channelsError, load: loadChannels } = useSalesChannels();
const { articles: products, loadError: productsError, load: loadProducts } = useProducts();
const failure = firstError(orderError, rulesError, channelsError, productsError);
const load = () => loadOrder(props.orderId);
const { run } = useMutation({ reload: load });
const done = useSaved({ reload: load });
const noteOpen = ref(false);
const mergeOpen = ref(false);
const refundConsequence = computed(() => (order.value ? refundConsequenceOf(order.value) : ''));

async function onNoteSaved() {
    noteOpen.value = false;
    await done(t('orders.note.saved'));
}

async function onMerged(other: { reference: string }) {
    mergeOpen.value = false;
    await done(t('orders.merge.done', { reference: other.reference }));
}

const onRefund = () => run(() => refund(props.orderId), t('orders.detail.refunded'));

async function onDelete() {
    await remove(props.orderId);
    leaveAfterSave(listUrl('/orders'));
}

const submitNote = (payload: NotePayload) => annotate(props.orderId, payload);
const submitMerge = (otherOrderId: string) => mergeWith(props.orderId, otherOrderId);
const loadCandidates = () => candidates(props.orderId);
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
                v-if="order && !order.refundedAt && !order.refundAtSource"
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
            <Notice v-if="!order.refundedAt && order.refundAtSource">
                {{ t('orders.detail.refundAtSource') }}
                <a v-if="order.refundAtSource.url" class="order-detail-page__site-link" :href="order.refundAtSource.url" target="_blank" rel="noopener">{{ t('orders.detail.siteOrders') }}</a>
            </Notice>
            <div class="order-detail-page__grid">
                <div class="order-detail-page__main">
                    <OrderArticlesCard :order="order" :products="products" :reload="load" />
                    <OrderSuppliesCard :order="order" :channels="channels" :reload="load" />
                </div>
                <div class="order-detail-page__side">
                    <OrderSummaryCard :order="order" :discount-rules="discountRules" :reload="load" />
                    <OrderNote :note="order.note" @edit="noteOpen = true" />
                </div>
            </div>
        </div>

        <BaseModal v-model:open="noteOpen" size="sm" :context="order?.reference" :title="t('orders.note.title')">
            <NoteForm v-if="noteOpen && order" v-bind="order.note ? { note: order.note } : {}" :submit="submitNote" @saved="onNoteSaved" @cancel="noteOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="mergeOpen" size="md" :context="order?.reference" :title="t('orders.merge.title')">
            <MergeOrderForm v-if="mergeOpen && order" :order="order" :candidates="loadCandidates" :submit="submitMerge" @merged="onMerged" @cancel="mergeOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.order-detail-page { display: flex; flex-direction: column; gap: var(--space-4); container-type: inline-size; }
.order-detail-page__grid { display: grid; grid-template-columns: minmax(0, 1fr) 20rem; gap: var(--space-4); align-items: start; }
.order-detail-page__site-link { color: inherit; font-weight: 600; }
.order-detail-page__main, .order-detail-page__side { display: flex; flex-direction: column; gap: var(--space-4); }

@container (max-width: 52rem) { .order-detail-page__grid { grid-template-columns: minmax(0, 1fr); } }
</style>
