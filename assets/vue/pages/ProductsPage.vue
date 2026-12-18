<script setup>
import { computed, onMounted, ref } from 'vue';
import { Toggle } from 'reka-ui';
import { PackageMinus, Tags, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import PageMenu from '../components/layout/PageMenu.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import FormModal from '../components/ui/FormModal.vue';
import ProductBatchForm from '../components/products/ProductBatchForm.vue';
import ProductFilters from '../components/products/ProductFilters.vue';
import MoveVariantForm from '../components/products/MoveVariantForm.vue';
import ProductForm from '../components/products/ProductForm.vue';
import ProductList from '../components/products/ProductList.vue';
import StockPotential from '../components/stock/StockPotential.vue';
import { sumPotential } from '../composables/useStockPotential.js';
import ProductTypesModal from '../components/products/ProductTypesModal.vue';
import RestockForm from '../components/products/RestockForm.vue';
import StockHistory from '../components/products/StockHistory.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import FilterTags from '../components/ui/FilterTags.vue';
import SelectionBar from '../components/ui/SelectionBar.vue';
import { KINDS, useProductFilters } from '../composables/useProductFilters.js';
import { useProducts } from '../composables/useProducts.js';
import { useProductTypes } from '../composables/useProductTypes.js';
import { useSalesChannels } from '../composables/useSalesChannels.js';
import { firstError } from '../composables/loadErrors.ts';
import { useServices } from '../composables/useServices.js';
import { useStock } from '../composables/useStock.js';
import { useModalTarget } from '../composables/useModalTarget.js';
import { useMutation } from '../composables/useMutation.js';
import { useSaved } from '../composables/useSaved.js';
import { typeColors } from '../composables/useTypeColor.js';

const { products, activeProducts, loadError, load, create, update, batchUpdate, removeSelected, moveVariant, remove, archive, restore } = useProducts();
const { types, activeTypes, load: loadTypes } = useProductTypes();
const colors = computed(() => typeColors(types.value));
const filters = useProductFilters(products, types, activeTypes, colors);
const productTags = computed(() => filters.tags.value.map((tag) => ({
    filter: t(`products.filters.${tag.filter}`),
    value: tag.value,
    label: tag.label,
    color: tag.color,
    kind: tag.filter,
})));
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const { restock } = useStock();
const { channels, loadError: channelsError, load: loadChannels } = useSalesChannels();
const listError = firstError(loadError, channelsError);
const reloadList = () => Promise.all([load(), loadChannels()]);

const modalOpen = ref(false);
const productSummary = ref('');
const typesOpen = ref(false);
const batchOpen = ref(false);
const { target: moving, open: moveOpen } = useModalTarget();
const editing = ref(null);
const { target: restocking, open: restockOpen } = useModalTarget();
const { target: viewingStock, open: historyOpen } = useModalTarget();

const shownPotential = computed(() => sumPotential(filters.filtered.value));
const creatingSupply = computed(() => filters.kind.value === KINDS.supply);
const modalTitle = computed(() => t(editing.value ? 'products.page.editTitle' : creatingSupply.value ? 'products.page.newSupply' : 'products.page.new'));
const submit = (payload) => (editing.value ? update(editing.value.id, payload) : create(payload));
const selectedProducts = computed(() => {
    const selected = new Set(filters.selectedIds.value);
    return products.value.filter((product) => selected.has(product.id));
});
const submitBatch = (changes) => batchUpdate({ productIds: filters.selectedIds.value, ...changes });

function openCreate() {
    editing.value = null;
    modalOpen.value = true;
}

function openEdit(product) {
    editing.value = product;
    modalOpen.value = true;
}

async function onSaved(name) {
    modalOpen.value = false;
    await done(t(editing.value ? 'products.toast.updated' : 'products.toast.added', { name }));
}

async function onMoved({ variant, target }) {
    moving.value = null;
    await done(t(variant ? 'products.toast.movedToVariant' : 'products.toast.moved', { target, variant }));
}

async function onRestocked({ quantity, variant }) {
    const name = restocking.value.displayName;
    restocking.value = null;
    await done(t('products.toast.restockedInto', { name: variant ? `${name} — ${variant}` : name }, quantity));
}

async function onRemove(product) {
    if (await run(() => remove(product.id), t('products.toast.removed', { name: product.displayName }))) {
        filters.selectedIds.value = filters.selectedIds.value.filter((id) => id !== product.id);
    }
}

async function onRemoveSelected() {
    if (await run(() => removeSelected(filters.selectedIds.value), ({ deleted }) => t('products.toast.selectionRemoved', deleted))) {
        filters.clearSelection();
    }
}

async function onArchive(product) {
    if (await run(() => archive(product.id), t('products.toast.archived', { name: product.displayName }), { undo: () => onRestore(product) })) {
        filters.selectedIds.value = filters.selectedIds.value.filter((id) => id !== product.id);
    }
}

async function onRestore(product) {
    await run(() => restore(product.id), t('products.toast.restored', { name: product.displayName }));
}

async function onTypeSaved(name, created) {
    await done(t(created ? 'products.toast.typeCreated' : 'products.toast.typeUpdated', { name }));
}

async function onBatchSaved(count) {
    batchOpen.value = false;
    filters.clearSelection();
    await done(t('products.toast.batchUpdated', count));
}

const services = useServices();
const exportItems = computed(() => services.services.value
    .filter((service) => service.exportsCatalogue)
    .map((service) => ({ label: t('products.page.exportFor', { service: service.label }), href: `/api/services/${service.key}/catalogue.csv`, download: true })));

onMounted(() => Promise.all([load(), loadTypes(), services.load(), loadChannels()]));
</script>

<template>
    <AppLayout :title="t('products.page.title')">
        <template #actions>
            <BaseButton variant="secondary" @click="typesOpen = true"><Tags size="1rem" aria-hidden="true" /> {{ t('products.page.types') }}</BaseButton>
            <PageMenu :items="exportItems" />
            <BaseButton @click="openCreate">{{ t(creatingSupply ? 'products.page.newSupply' : 'products.page.new') }}</BaseButton>
        </template>

        <BaseCard>
            <ProductFilters
                v-model:kind="filters.kind.value"
                v-model:type-ids="filters.typeIds.value"
                v-model:variants="filters.variants.value"
                v-model:archived="filters.archived.value"
                v-model:search="filters.search.value"
                :archived-count="filters.archivedCount.value"
                :type-options="filters.typeOptions.value"
                :variant-options="filters.variantOptions.value"
                :count="t('products.list.count', filters.filtered.value.length)"
                :result-label="t('products.list.count', filters.filtered.value.length)"
                :selecting="filters.selectedIds.value.length > 0"
            >
                <template #selection>
                    <SelectionBar :summary="t('products.selection.count', filters.selectedIds.value.length)" @clear="filters.clearSelection">
                        <BaseButton variant="secondary" @click="batchOpen = true">{{ t('products.selection.edit') }}</BaseButton>
                        <ConfirmButton
                            variant="danger"
                            destructive
                            :label="t('products.selection.delete')"
                            :title="t('products.selection.confirmDelete', filters.selectedIds.value.length)"
                            :confirm-label="t('products.selection.deleteConfirm', filters.selectedIds.value.length)"
                            :message="t('products.selection.deleteMessage')"
                            @confirm="onRemoveSelected"
                        />
                    </SelectionBar>
                </template>
            </ProductFilters>
            <FilterTags :tags="productTags" @remove="filters.removeTag" @clear="filters.clearTags">
                <Toggle v-if="filters.lowStockCount.value > 0 || filters.lowStock.value" v-model="filters.lowStock.value" class="chip chip--warning">
                    <PackageMinus size="0.875rem" aria-hidden="true" />
                    {{ t('products.filters.lowStock', filters.lowStockCount.value) }}
                </Toggle>
                <Toggle v-if="filters.missingCostCount.value > 0 || filters.missingCost.value" v-model="filters.missingCost.value" class="chip chip--warning">
                    <TriangleAlert size="0.875rem" aria-hidden="true" />
                    {{ t('products.filters.missingCost', filters.missingCostCount.value) }}
                </Toggle>
            </FilterTags>
            <section v-if="filters.kind.value === KINDS.article && shownPotential.units > 0" class="products-page__potential" :aria-label="t('stock.potential.filtered')">
                <StockPotential :potential="shownPotential" :with-note="false" />
            </section>
            <ProductList
                v-model:checked-ids="filters.selectedIds.value"
                :products="filters.filtered.value"
                :stock-variants="filters.variants.value"
                :channels="channels"
                :priced="filters.kind.value === KINDS.article"
                :filtered="filters.filtering.value"
                :all-selected="filters.allVisibleSelected.value"
                :type-colors="colors"
                :error="listError"
                :selected-id="modalOpen ? editing?.id ?? null : null"
                @retry="reloadList"
                @reset="filters.reset"
                @toggle-all="filters.toggleAllVisible"
                @edit="openEdit"
                @move="moving = $event"
                @restock="restocking = $event"
                @history="viewingStock = $event"
                @remove="onRemove"
                @archive="onArchive"
                @restore="onRestore"
            />
        </BaseCard>

        <FormModal v-model:open="modalOpen" size="lg" :context="productSummary" :title="modalTitle">
            <ProductForm v-model:summary="productSummary" :product="editing" :kind="filters.kind.value" :submit="submit" :channels="channels" @saved="onSaved" @cancel="modalOpen = false" />
        </FormModal>
        <FormModal v-model:open="moveOpen" size="lg" :context="moving?.displayName" :title="t(moving?.variants.length ? 'products.page.moveVariantTitle' : 'products.page.makeVariantTitle')">
            <MoveVariantForm v-if="moving" :product="moving" :products="activeProducts" :submit="(payload) => moveVariant(moving.id, payload)" @moved="onMoved" @cancel="moving = null" />
        </FormModal>
        <FormModal v-model:open="restockOpen" :context="restocking?.displayName" :title="t('products.page.restockTitle')">
            <RestockForm v-if="restocking" :product="restocking" :submit="restock" @saved="onRestocked" @cancel="restocking = null" />
        </FormModal>
        <BaseModal v-model:open="historyOpen" size="lg" :context="viewingStock?.displayName" :title="t('products.page.stockTitle')">
            <StockHistory v-if="viewingStock" :product="viewingStock" />
        </BaseModal>
        <ProductTypesModal v-model:open="typesOpen" @saved="onTypeSaved" @renamed="load" @changed="load" />
        <FormModal v-model:open="batchOpen" size="lg" :context="t('products.batch.intro', filters.selectedIds.value.length)" :title="t('products.page.batchTitle')" :focus-field="false">
            <ProductBatchForm :count="filters.selectedIds.value.length" :products="selectedProducts" :channels="channels" :submit="submitBatch" @saved="onBatchSaved" @cancel="batchOpen = false" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.products-page__potential { margin-bottom: var(--space-4); padding: var(--space-3) var(--space-4); border-radius: var(--radius); background: var(--color-bg); }
</style>
