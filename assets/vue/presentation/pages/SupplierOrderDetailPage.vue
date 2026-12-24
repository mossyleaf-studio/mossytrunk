<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import DataTable from '../components/ui/DataTable.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import MoneyAmount from '../components/ui/MoneyAmount.vue';
import QuantityGap from '../components/ui/QuantityGap.vue';
import StatusBadge from '../components/ui/StatusBadge.vue';
import BackLink from '../components/ui/BackLink.vue';
import MergeSupplierOrderForm from '../components/purchasing/MergeSupplierOrderForm.vue';
import SupplierOrderForm from '../components/purchasing/SupplierOrderForm.vue';
import SupplierOrderReception from '../components/purchasing/SupplierOrderReception.vue';
import type { SupplierOrder, SupplierOrderPayload } from '../../domain/supplierOrder.ts';
import { formatDate, formatDateTime } from '../../composables/useDate.ts';
import { formatCents, formatRate } from '../../composables/useMoney.ts';
import { leaveAfterSave } from '../../composables/useNavigation.ts';
import { firstError } from '../../composables/loadErrors.ts';
import { listUrl } from '../../composables/useQueryState.ts';
import { useProducts } from '../../composables/useProducts.ts';
import { useCategories } from '../../composables/useCategories.ts';
import { SUPPLIER_ORDER_STATUSES, useSupplierOrders } from '../../composables/useSupplierOrders.ts';
import { useSuppliers } from '../../composables/useSuppliers.ts';
import { useSaved } from '../../composables/useSaved.ts';
import { useMutation } from '../../composables/useMutation.ts';

const { t } = useI18n();

const props = defineProps<{ orderId: string }>();

const { loadOne, update, remove, receive, merge, list } = useSupplierOrders();
const { suppliers, loadError: suppliersError, load: loadSuppliers, save: saveSupplier } = useSuppliers();
const { products, loadError: productsError, load: loadProducts } = useProducts();
const { load: loadCategories } = useCategories();

const { run } = useMutation();
const done = useSaved({ reload: () => load() });

const order = ref<SupplierOrder | null>(null);
const orderError = ref<Error | null>(null);
const failure = firstError(orderError, suppliersError, productsError);
const editOpen = ref(false);
const mergeOpen = ref(false);
const receiving = ref(false);
const isOrdered = computed(() => order.value?.status === 'ordered');
const received = computed(() => order.value?.status === 'received');
const shared = computed(() => Boolean(order.value?.discount || order.value?.deliveryFees));
const leadingColumns = computed(() => 2 + Number(received.value));
const columnsBeforeTotal = computed(() => leadingColumns.value + 1 + (shared.value ? 1 + Number(Boolean(order.value?.discount)) + Number(Boolean(order.value?.deliveryFees)) : 0));

const load = () => loadOne(props.orderId, order, orderError);

async function saveAndReload(id: string | null | undefined, payload: Record<string, unknown>) {
    const supplier = await saveSupplier(id, payload);
    await loadSuppliers();
    return supplier;
}

const submitReception = (lines: { lineId: string; received: number | null }[]) => receive(props.orderId, lines);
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
            <StatusBadge :tone="SUPPLIER_ORDER_STATUSES[order.status].tone">{{ t(SUPPLIER_ORDER_STATUSES[order.status].label) }}</StatusBadge>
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

            <BaseCard v-else>
                <DataTable fit :items="order.lines">
                    <template #head>
                        <tr>
                            <th>{{ t('purchasing.detail.product') }}</th>
                            <th class="data-table__cell--number">{{ t('purchasing.detail.ordered') }}</th>
                            <th v-if="received" class="data-table__cell--number">{{ t('purchasing.detail.receivedQuantity') }}</th>
                            <th class="data-table__cell--number">{{ t('purchasing.detail.unitCost') }}</th>
                            <th v-if="shared" class="data-table__cell--number">{{ t('purchasing.detail.price') }}</th>
                            <th v-if="order.discount" class="data-table__cell--number">{{ t('purchasing.detail.discountShare') }}</th>
                            <th v-if="order.deliveryFees" class="data-table__cell--number">{{ t('purchasing.detail.feesShare') }}</th>
                            <th class="data-table__cell--number">{{ t(shared ? 'purchasing.detail.totalCost' : 'purchasing.detail.total') }}</th>
                        </tr>
                    </template>
                    <template #default="{ rows }">
                        <tr v-for="line in rows" :key="line.id">
                            <td>{{ line.label }}</td>
                            <td class="data-table__cell--number">{{ line.orderedQuantity }}</td>
                            <td v-if="received" class="data-table__cell--number">
                                <template v-if="line.receivedQuantity !== null">
                                    <QuantityGap :gap="line.receivedQuantity - line.orderedQuantity" surplus="success" class="supplier-order-page__gap" />
                                    {{ line.receivedQuantity }}
                                </template>
                            </td>
                            <td class="data-table__cell--number">
                                <template v-if="line.unitCost !== null">
                                    <MoneyAmount :cents="line.unitCost" />
                                    <span v-if="line.unitCost !== line.plannedUnitCost" class="supplier-order-page__planned">{{ t('purchasing.detail.planned') }} <MoneyAmount :cents="line.plannedUnitCost" /></span>
                                </template>
                                <span v-else-if="line.receivedQuantity === 0" class="supplier-order-page__muted">{{ t('purchasing.detail.nothingReceived') }}</span>
                                <MoneyAmount v-else :cents="line.plannedUnitCost" />
                            </td>
                            <td v-if="shared" class="data-table__cell--number"><MoneyAmount :cents="line.totalPrice" :currency="order.currency" /></td>
                            <td v-if="order.discount" class="data-table__cell--number supplier-order-page__share">
                                <template v-if="line.discountShare">−<MoneyAmount :cents="line.discountShare" :currency="order.currency" /></template>
                            </td>
                            <td v-if="order.deliveryFees" class="data-table__cell--number supplier-order-page__share">
                                <template v-if="line.feesShare">+<MoneyAmount :cents="line.feesShare" :currency="order.currency" /></template>
                            </td>
                            <td class="data-table__cell--number"><MoneyAmount :cents="line.landedCost" :currency="order.currency" /></td>
                        </tr>
                    </template>
                    <template #foot>
                        <template v-if="shared">
                            <tr class="supplier-order-page__breakdown">
                                <td :colspan="columnsBeforeTotal">{{ t('purchasing.detail.products') }}</td>
                                <td class="data-table__cell--number"><MoneyAmount :cents="order.subtotal" :currency="order.currency" /></td>
                            </tr>
                            <tr v-if="order.discount" class="supplier-order-page__breakdown">
                                <td :colspan="columnsBeforeTotal">{{ t('purchasing.detail.discount') }}</td>
                                <td class="data-table__cell--number">−<MoneyAmount :cents="order.discount" :currency="order.currency" /></td>
                            </tr>
                            <tr v-if="order.deliveryFees" class="supplier-order-page__breakdown">
                                <td :colspan="columnsBeforeTotal">{{ t('purchasing.detail.delivery') }}</td>
                                <td class="data-table__cell--number"><MoneyAmount :cents="order.deliveryFees" :currency="order.currency" /></td>
                            </tr>
                        </template>
                        <tr>
                            <td>{{ t('purchasing.detail.totalPaid') }}</td>
                            <td class="data-table__cell--number">{{ order.orderedUnits }}</td>
                            <td v-if="received" class="data-table__cell--number">{{ order.receivedUnits }}</td>
                            <td :colspan="columnsBeforeTotal - leadingColumns" />
                            <td class="data-table__cell--number"><MoneyAmount :cents="order.total" :currency="order.currency" /></td>
                        </tr>
                        <tr v-if="order.currency !== 'EUR'" class="supplier-order-page__breakdown">
                            <td :colspan="columnsBeforeTotal + 1" class="data-table__cell--number">{{ t('purchasing.detail.exchangeRate') }} 1 $ = {{ formatRate(order.exchangeRate) }} € · {{ t('purchasing.form.inEuros', { amount: formatCents(order.totalInEuros) }) }}</td>
                        </tr>
                    </template>
                                </DataTable>
            </BaseCard>
        </div>

        <BaseModal v-model:open="editOpen" :context="order?.reference" :title="t('purchasing.detail.editTitle')" variant="large">
            <SupplierOrderForm
                v-if="order"
                :order="order"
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
.supplier-order-page { display: flex; flex-direction: column; gap: var(--space-5); }
.supplier-order-page tr.supplier-order-page__breakdown td { color: var(--color-muted); font-weight: 400; }
.supplier-order-page__facts { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.supplier-order-page__facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.supplier-order-page__facts > div { min-width: 0; overflow-wrap: anywhere; }
.supplier-order-page__facts dd { margin: 0; font-weight: 600; }
.supplier-order-page__gap { margin-right: var(--space-1); }
.supplier-order-page__planned { display: block; color: var(--color-muted); font-size: var(--font-size-xs); }
.supplier-order-page__share { color: var(--color-muted); font-size: var(--font-size-md); }
.supplier-order-page__muted { color: var(--color-subtle); }
</style>
