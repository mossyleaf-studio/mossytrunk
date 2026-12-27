<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import BackLink from '../components/ui/BackLink.vue';
import MergeSupplierOrderForm from '../components/purchasing/MergeSupplierOrderForm.vue';
import SupplierOrderForm from '../components/purchasing/SupplierOrderForm.vue';
import SupplierOrderLinesTable from '../components/purchasing/SupplierOrderLinesTable.vue';
import SupplierOrderReception from '../components/purchasing/SupplierOrderReception.vue';
import type { ReceivedLinePayload, SupplierOrder, SupplierOrderPayload } from '../../domain/supplierOrder.ts';
import { formatDate, formatDateTime } from '../../i18n/useDate.ts';
import { leaveAfterSave } from '../../application/useNavigation.ts';
import { firstError } from '../../application/loadErrors.ts';
import { listUrl } from '../../application/useQueryState.ts';
import { useProductChoices } from '../../application/useProductChoices.ts';
import { useCategories } from '../../application/useCategories.ts';
import { useSupplierOrders } from '../../application/useSupplierOrders.ts';
import { SUPPLIER_ORDER_STATUSES } from '../composables/supplierOrderWording.ts';
import { useSuppliers } from '../../application/useSuppliers.ts';
import { useSaved } from '../../application/useSaved.ts';
import { useMutation } from '../../application/useMutation.ts';

const { t } = useI18n();

const props = defineProps<{ orderId: string }>();

const { loadOne, update, remove, receive, merge, list } = useSupplierOrders();
const { suppliers, loadError: suppliersError, load: loadSuppliers, saveAndReload } = useSuppliers();
const { products, loadError: productsError, load: loadProducts } = useProductChoices();
const { categories, load: loadCategories } = useCategories();

const { run } = useMutation();
const done = useSaved({ reload: () => load() });

const order = ref<SupplierOrder | null>(null);
const orderError = ref<Error | null>(null);
const failure = firstError(orderError, suppliersError, productsError);
const editOpen = ref(false);
const mergeOpen = ref(false);
const receiving = ref(false);
const isOrdered = computed(() => order.value?.status === 'ordered');
const load = () => loadOne(props.orderId, order, orderError);

const submitReception = (lines: ReceivedLinePayload[]) => receive(props.orderId, lines);
const submitOrder = (payload: SupplierOrderPayload) => update(props.orderId, payload);
const submitMerge = (absorbedId: string) => merge(props.orderId, absorbedId);

async function onSaved() {
    editOpen.value = false;
    await done(t('purchasing.detail.updated', { reference: order.value?.reference }));
}

async function onRemove() {
    if (await run(() => remove(props.orderId), t('purchasing.detail.deleted', { reference: order.value?.reference }))) leaveAfterSave(listUrl('/supplier-orders'));
}

async function onMerged(absorbed: SupplierOrder) {
    mergeOpen.value = false;
    await done(t('purchasing.detail.merged', { reference: absorbed.reference, target: order.value?.reference }), () => Promise.all([load(), loadProducts()]));
}

async function onReceived() {
    receiving.value = false;
    await done(t('purchasing.detail.received', { reference: order.value?.reference }));
}

const hideFromReaders = (badge: Element) => badge.setAttribute('aria-hidden', 'true');

const reload = () => Promise.all([load(), loadSuppliers(), loadProducts(), loadCategories()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="order?.reference ?? t('purchasing.detail.title')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/supplier-orders')">{{ t('purchasing.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="order && !receiving">
                <ConfirmButton
                    v-if="isOrdered"
                    destructive
                    variant="delete"
                    :label="t('common.delete')"
                    :title="t('purchasing.detail.deleteTitle', { reference: order.reference })"
                    :confirm-label="t('purchasing.detail.deleteConfirm')"
                    :message="t('purchasing.detail.deleteMessage')"
                    @confirm="onRemove"
                />
                <BaseButton variant="secondary" @click="mergeOpen = true">{{ t('purchasing.detail.merge') }}</BaseButton>
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <BaseButton v-if="isOrdered" @click="receiving = true">{{ t('purchasing.detail.unpack') }}</BaseButton>
            </template>
        </template>

        <template v-if="order" #badge>
            <span class="supplier-order-page__status">
                <Transition name="supplier-order-page__badge" @before-leave="hideFromReaders">
                    <StatusBadge :key="order.status" :tone="SUPPLIER_ORDER_STATUSES[order.status].tone">{{ t(SUPPLIER_ORDER_STATUSES[order.status].label) }}</StatusBadge>
                </Transition>
            </span>
        </template>

        <div v-if="order" class="supplier-order-page">
            <BaseCard>
                <dl class="supplier-order-page__facts">
                    <div><dt>{{ t('purchasing.detail.supplier') }}</dt><dd>{{ order.supplier.name }}</dd></div>
                    <div v-if="order.supplierReference"><dt>{{ t('purchasing.detail.supplierReference') }}</dt><dd>{{ order.supplierReference }}</dd></div>
                    <div><dt>{{ t('purchasing.detail.orderedOn') }}</dt><dd>{{ formatDate(order.orderedOn) }}</dd></div>
                    <div v-if="order.receivedAt"><dt>{{ t('purchasing.detail.receivedAt') }}</dt><dd>{{ formatDateTime(order.receivedAt) }}</dd></div>
                </dl>
            </BaseCard>

            <SupplierOrderReception v-if="receiving" :order="order" :submit="submitReception" @received="onReceived" @cancel="receiving = false" />

            <SupplierOrderLinesTable v-else :order="order" />
        </div>

        <BaseModal v-model:open="editOpen" :context="order?.reference" :title="t('purchasing.detail.editTitle')" variant="large">
            <SupplierOrderForm
                v-if="order"
                :order="order"
                :categories="categories"
                :products="products"
                :suppliers="suppliers"
                :save-supplier="saveAndReload"
                :submit="submitOrder"
                :reload-products="loadProducts"
                @saved="onSaved"
                @cancel="editOpen = false"
            />
        </BaseModal>
        <BaseModal v-model:open="mergeOpen" :context="order?.reference" :title="t('purchasing.detail.mergeTitle')">
            <MergeSupplierOrderForm v-if="mergeOpen && order" :order="order" :orders="list" :submit="submitMerge" @merged="onMerged" @cancel="mergeOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.supplier-order-page__status { display: inline-grid; justify-items: start; }
.supplier-order-page__status > * { grid-area: 1 / 1; }

@media (prefers-reduced-motion: no-preference) {
    .supplier-order-page__badge-enter-active,
    .supplier-order-page__badge-leave-active { transition: opacity var(--duration-200) var(--ease-out); }
    .supplier-order-page__badge-enter-from,
    .supplier-order-page__badge-leave-to { opacity: 0; }
}

.supplier-order-page { display: flex; flex-direction: column; gap: var(--space-5); }
.supplier-order-page__facts { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.supplier-order-page__facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.supplier-order-page__facts > div { min-width: 0; overflow-wrap: anywhere; }
.supplier-order-page__facts dd { margin: 0; font-weight: 600; }
</style>
