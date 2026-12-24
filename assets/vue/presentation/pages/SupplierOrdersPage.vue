<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import ListToolbar from '../components/ui/ListToolbar.vue';
import ChoiceGroup from '../components/ui/ChoiceGroup.vue';
import SupplierManager from '../components/purchasing/SupplierManager.vue';
import SupplierOrderForm from '../components/purchasing/SupplierOrderForm.vue';
import SupplierOrderList from '../components/purchasing/SupplierOrderList.vue';
import { useProducts } from '../../composables/useProducts.ts';
import { useCategories } from '../../composables/useCategories.ts';
import { useSupplierOrders } from '../../composables/useSupplierOrders.ts';
import type { SupplierOrderPayload } from '../../domain/supplierOrder.ts';
import { useSuppliers } from '../../composables/useSuppliers.ts';
import { queryText, takeQuery } from '../../composables/useQueryState.ts';
import { useSaved } from '../../composables/useSaved.ts';
import { firstError } from '../../composables/loadErrors.ts';
import { formatCents } from '../../composables/useMoney.ts';
import { listedTotal } from '../../domain/supplierOrdersTotal.ts';

const { t } = useI18n();

const { orders, loadError, load, create } = useSupplierOrders();
const { suppliers, loadError: suppliersError, load: loadSuppliers, save: saveSupplier } = useSuppliers();
const listError = firstError(loadError, suppliersError);
const reloadList = () => Promise.all([load(), loadSuppliers()]);
const { products, load: loadProducts } = useProducts();
const { load: loadCategories } = useCategories();

const done = useSaved({ reload: () => load() });

const restock = ref<string | null>(takeQuery('restock'));
const restockSupplier = ref(takeQuery('supplier') ?? '');
const formOpen = ref(restock.value !== null);
const suppliersOpen = ref(false);
const status = queryText('status', 'ordered');

const awaiting = computed(() => orders.value.filter((order) => order.status === 'ordered'));
const visible = computed(() => (status.value === 'all' ? orders.value : orders.value.filter((order) => order.status === status.value)));
const total = computed(() => {
    const listed = listedTotal(visible.value);
    return listed && formatCents(listed.total, listed.currency);
});
const filters = computed(() => [
    { value: 'ordered', label: t('purchasing.page.filters.ordered', { count: awaiting.value.length }) },
    { value: 'received', label: t('purchasing.page.filters.received') },
    { value: 'all', label: t('purchasing.page.filters.all') },
]);

async function saveAndReload(id: string | null | undefined, payload: Record<string, unknown>) {
    const supplier = await saveSupplier(id, payload);
    await loadSuppliers();
    return supplier;
}

watch(formOpen, (open) => {
    if (open) return;
    restock.value = null;
    restockSupplier.value = '';
});

function place(payload: SupplierOrderPayload) {
    return create({ ...payload, restockId: restock.value });
}

async function onOrderSaved() {
    formOpen.value = false;
    status.value = 'ordered';
    await done(t('purchasing.page.orderPlaced'));
}

async function onSupplierSaved(name: string) {
    await done(t('purchasing.page.supplierSaved', { name }), () => Promise.all([loadSuppliers(), load()]));
}

onMounted(async () => {
    await Promise.all([load(), loadSuppliers(), loadProducts(), loadCategories()]);
    if (status.value === 'ordered' && awaiting.value.length === 0 && orders.value.length > 0) {
        status.value = 'all';
    }
});
</script>

<template>
    <AppLayout :title="t('purchasing.page.title')">
        <template #actions>
            <BaseButton variant="secondary" @click="suppliersOpen = true">{{ t('purchasing.page.suppliers') }}</BaseButton>
            <BaseButton @click="formOpen = true">{{ t('purchasing.page.newOrder') }}</BaseButton>
        </template>

        <BaseCard>
            <ListToolbar :count="t('purchasing.list.count', visible.length)" :total="total">
                <ChoiceGroup v-model="status" class="supplier-orders-page__filters" :aria-label="t('purchasing.page.filterLabel')">
                    <ToggleGroupItem v-for="filter in filters" :key="filter.value" :value="filter.value" class="chip">{{ filter.label }}</ToggleGroupItem>
                </ChoiceGroup>
            </ListToolbar>
            <SupplierOrderList :orders="visible" :filtered="orders.length > 0" :error="listError ?? undefined" @retry="reloadList" @reset="status = 'all'" />
        </BaseCard>

        <BaseModal v-model:open="formOpen" :title="t('purchasing.page.newOrderTitle')" variant="large">
            <SupplierOrderForm :products="products" :suppliers="suppliers" :supplier-id="restockSupplier" :save-supplier="saveAndReload" :submit="place" :reload-products="loadProducts" @saved="onOrderSaved" @cancel="formOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="suppliersOpen" size="lg" :title="t('purchasing.page.suppliers')">
            <SupplierManager :suppliers="suppliers" :save="saveSupplier" @saved="onSupplierSaved" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.supplier-orders-page__filters { display: flex; gap: var(--space-2); flex-wrap: wrap; }
</style>
