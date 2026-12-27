<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Tags } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import PageMenu from '../components/layout/PageMenu.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import ProductBatchForm from '../components/products/ProductBatchForm.vue';
import ProductFilters from '../components/products/ProductFilters.vue';
import MoveVariantForm from '../components/products/MoveVariantForm.vue';
import ProductForm from '../components/products/ProductForm.vue';
import ProductList from '../components/products/ProductList.vue';
import ProductCaption from '../components/products/ProductCaption.vue';
import { sumPotential } from '../../domain/useStockPotential.ts';
import CategoriesModal from '../components/products/CategoriesModal.vue';
import RestockForm from '../components/products/RestockForm.vue';
import StockHistory from '../components/products/StockHistory.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import FilterTags from '../components/ui/FilterTags.vue';
import SelectionBar from '../components/ui/SelectionBar.vue';
import { KINDS, useProductFilters } from '../composables/useProductFilters.ts';
import { useProducts } from '../../application/useProducts.ts';
import { useProductWrites } from '../../application/useProductWrites.ts';
import { useProductSelection } from '../composables/useProductSelection.ts';
import { useCatalogueExports } from '../composables/useCatalogueExports.ts';
import type { MoveVariantPayload, ProductBatchChanges, ProductPayload } from '../../domain/productPayload.ts';
import { useCategories } from '../../application/useCategories.ts';
import { useCategoryWrites } from '../../application/useCategoryWrites.ts';
import { useSalesChannels } from '../../application/useSalesChannels.ts';
import { firstError } from '../../application/loadErrors.ts';
import type { Product } from '../../domain/product.ts';
import { useStockWrites } from '../../application/useStockWrites.ts';
import { useModalTarget } from '../composables/useModalTarget.ts';
import { useMutation } from '../../application/useMutation.ts';
import { useSaved } from '../../application/useSaved.ts';
import { categoryColors } from '../composables/useCategoryColor.ts';

const { products, activeProducts, loadError, load } = useProducts();
const { create, update, remove, archive, restore, batchUpdate, removeSelected, moveVariant } = useProductWrites();
const { categories, activeCategories, load: loadCategories } = useCategories();
const { create: createCategory } = useCategoryWrites();
const colors = computed(() => categoryColors(categories.value));
const filters = useProductFilters(products, categories, activeCategories, colors);
const productTags = computed(() => filters.tags.value.map((tag) => ({ ...tag, filter: t(`products.filters.${tag.kind}`) })));
const { run } = useMutation({ reload: () => load() });
const done = useSaved({ reload: () => load() });
const { t } = useI18n();
const { restock } = useStockWrites();
const { channels, loadError: channelsError, load: loadChannels } = useSalesChannels();
const listError = firstError(loadError, channelsError);
const reloadList = () => Promise.all([load(), loadChannels()]);

const modalOpen = ref(false);
const productSummary = ref('');
const categoriesOpen = ref(false);
const batchOpen = ref(false);
const { target: moving, open: moveOpen } = useModalTarget<Product>();
const editing = ref<Product>();
const { target: restocking, open: restockOpen } = useModalTarget<Product>();
const { target: viewingStock, open: historyOpen } = useModalTarget<Product>();

const shownPotential = computed(() => sumPotential(filters.filtered.value));
const creatingSupply = computed(() => filters.kind.value === KINDS.supply);
const modalTitle = computed(() => t(editing.value ? 'products.page.editTitle' : creatingSupply.value ? 'products.page.newSupply' : 'products.page.new'));
const submit = (payload: ProductPayload) => (editing.value ? update(editing.value.id, payload) : create(payload));
const { selected: selectedProducts, summary: selectionSummary, deleteMessage, untick } = useProductSelection(products, filters.selectedIds, filters.hiddenSelectedCount);
const submitMove = (payload: MoveVariantPayload) => (moving.value ? moveVariant(moving.value.id, payload) : Promise.resolve());
const submitBatch = (changes: ProductBatchChanges) => batchUpdate({ productIds: filters.selectedIds.value, ...changes });

function openCreate() {
    editing.value = undefined;
    modalOpen.value = true;
}

function openEdit(product: Product) {
    editing.value = product;
    modalOpen.value = true;
}

async function onSaved(name: string) {
    modalOpen.value = false;
    await done(t(editing.value ? 'products.toast.updated' : 'products.toast.added', { name }));
}

async function onMoved({ variant, target }: { variant: string | null; target: string }) {
    moving.value = null;
    await done(t(variant ? 'products.toast.movedToVariant' : 'products.toast.moved', { target, variant }));
}

async function onRestocked({ quantity, variant }: { quantity: number; variant: string | null }) {
    const name = restocking.value?.displayName ?? '';
    restocking.value = null;
    await done(t('products.toast.restockedInto', { name: variant ? `${name} — ${variant}` : name }, quantity));
}

async function onRemove(product: Product) {
    await run(async () => {
        await remove(product.id);
        untick(product.id);
    }, t('products.toast.removed', { name: product.displayName }));
}

async function onRemoveSelected() {
    await run(async () => {
        const result = await removeSelected(filters.selectedIds.value);
        filters.clearSelection();
        return result;
    }, ({ deleted }) => t('products.toast.selectionRemoved', deleted));
}

async function onArchive(product: Product) {
    await run(async () => {
        await archive(product.id);
        untick(product.id);
    }, t('products.toast.archived', { name: product.displayName }), { undo: () => void onRestore(product) });
}

async function onRestore(product: Product) {
    await run(() => restore(product.id), t('products.toast.restored', { name: product.displayName }));
}

async function onCategorySaved(name: string, created: boolean) {
    await done(t(created ? 'products.toast.categoryCreated' : 'products.toast.categoryUpdated', { name }));
}

async function onBatchSaved(count: number) {
    batchOpen.value = false;
    filters.clearSelection();
    await done(t('products.toast.batchUpdated', count));
}

const catalogueExports = useCatalogueExports();
const exportItems = catalogueExports.items;

onMounted(() => Promise.all([load(), loadCategories(), catalogueExports.load(), loadChannels()]));
</script>

<template>
    <AppLayout :title="t('products.page.title')">
        <template #actions>
            <BaseButton variant="secondary" @click="categoriesOpen = true"><Tags size="1rem" aria-hidden="true" /> {{ t('products.page.categories') }}</BaseButton>
            <PageMenu :items="exportItems" />
            <BaseButton @click="openCreate">{{ t(creatingSupply ? 'products.page.newSupply' : 'products.page.new') }}</BaseButton>
        </template>

        <BaseCard>
            <ProductFilters
                v-model:kind="filters.kind.value"
                v-model:category-ids="filters.categoryIds.value"
                v-model:collection-ids="filters.collectionIds.value"
                v-model:variants="filters.variants.value"
                v-model:archived="filters.archived.value"
                v-model:search="filters.search.value"
                :archived-count="filters.archivedCount.value"
                :category-options="filters.categoryOptions.value"
                :collection-options="filters.collectionOptions.value"
                :variant-options="filters.variantOptions.value"
                :count="t('products.list.count', filters.filtered.value.length)"
                :result-label="t('products.list.count', filters.filtered.value.length)"
            />
            <FilterTags :tags="productTags" @remove="filters.removeTag" @clear="filters.clearTags" />
            <ProductCaption
                v-model:low-stock="filters.lowStock.value"
                v-model:missing-cost="filters.missingCost.value"
                :potential="filters.kind.value === KINDS.article && shownPotential.units > 0 ? shownPotential : undefined"
                :low-stock-count="filters.lowStockCount.value"
                :missing-cost-count="filters.missingCostCount.value"
            />
            <ProductList
                v-model:checked-ids="filters.selectedIds.value"
                :products="filters.filtered.value"
                :stock-variants="filters.variants.value"
                :channels="channels"
                :priced="filters.kind.value === KINDS.article"
                :filtered="filters.filtering.value"
                :all-selected="filters.allVisibleSelected.value"
                :category-colors="colors"
                :error="listError"
                :selected-id="modalOpen ? editing?.id : undefined"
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
            <SelectionBar :open="filters.selectedIds.value.length > 0" :summary="selectionSummary" @clear="filters.clearSelection">
                <BaseButton variant="secondary" @click="batchOpen = true">{{ t('products.selection.edit') }}</BaseButton>
                <ConfirmButton
                    variant="danger"
                    destructive
                    :label="t('products.selection.delete')"
                    :title="t('products.selection.confirmDelete', filters.selectedIds.value.length)"
                    :confirm-label="t('products.selection.deleteConfirm', filters.selectedIds.value.length)"
                    :message="deleteMessage"
                    @confirm="onRemoveSelected"
                />
            </SelectionBar>
        </BaseCard>

        <BaseModal v-model:open="modalOpen" size="lg" :context="productSummary" :title="modalTitle">
            <ProductForm v-model:summary="productSummary" :product="editing" :categories="categories" :reload-categories="loadCategories" :create-category="createCategory" :kind="filters.kind.value" :submit="submit" :channels="channels" @saved="onSaved" @cancel="modalOpen = false" />
        </BaseModal>
        <BaseModal v-model:open="moveOpen" size="lg" :context="moving?.displayName" :title="t(moving?.variants.length ? 'products.page.moveVariantTitle' : 'products.page.makeVariantTitle')">
            <MoveVariantForm v-if="moving" :product="moving" :categories="categories" :products="activeProducts" :submit="submitMove" @moved="onMoved" @cancel="moving = null" />
        </BaseModal>
        <BaseModal v-model:open="restockOpen" :context="restocking?.displayName" :title="t('products.page.restockTitle')">
            <RestockForm v-if="restocking" :product="restocking" :submit="restock" @saved="onRestocked" @cancel="restocking = null" />
        </BaseModal>
        <BaseModal v-model:open="historyOpen" size="lg" :context="viewingStock?.displayName" :title="t('products.page.stockTitle')">
            <StockHistory v-if="viewingStock" :product="viewingStock" />
        </BaseModal>
        <CategoriesModal v-model:open="categoriesOpen" :categories="categories" @saved="onCategorySaved" @renamed="load" @changed="load" />
        <BaseModal v-model:open="batchOpen" size="lg" :context="t('products.batch.intro', filters.selectedIds.value.length)" :title="t('products.page.batchTitle')" :focus-field="false">
            <ProductBatchForm :count="filters.selectedIds.value.length" :products="selectedProducts" :categories="categories" :channels="channels" :submit="submitBatch" @saved="onBatchSaved" @cancel="batchOpen = false" />
        </BaseModal>
    </AppLayout>
</template>
