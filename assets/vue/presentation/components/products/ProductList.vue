<script setup lang="ts">
import { computed, toRef } from 'vue';
import { Archive, ArchiveRestore, FolderInput, PackagePlus, Pencil, Trash2 } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import BaseButton from '../ui/BaseButton.vue';
import RowActions from '../ui/RowActions.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import SortableHeader from '../ui/SortableHeader.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import StockBadge from './StockBadge.vue';
import CategoryMark from '../ui/CategoryMark.vue';
import { useCheckedRange } from '../../composables/useCheckedRange.ts';
import { useSort } from '../../composables/useSort.ts';
import { localDay } from '../../../domain/days.ts';
import { variantStock } from '../../../domain/useVariantStock.ts';
import { mainChannelOf, severalPrices } from '../../../domain/useChannelPrices.ts';
import { formatCents } from '../../../i18n/useMoney.ts';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { Product } from '../../../domain/product.ts';
import { present } from '../../../domain/present.ts';

const props = withDefaults(defineProps<{
    products: Product[];
    selectedId?: string | null | undefined;
    allSelected?: boolean;
    categoryColors: Map<string, string>;
    stockVariants?: (string | null)[];
    channels?: SalesChannel[];
    priced?: boolean;
    filtered?: boolean;
    error?: Error | null | undefined;
}>(), { selectedId: null, allSelected: false, stockVariants: () => [], channels: () => [], priced: true, filtered: false, error: null });
const emit = defineEmits<{ edit: [product: Product]; move: [product: Product]; remove: [product: Product]; archive: [product: Product]; restore: [product: Product]; 'toggle-all': []; restock: [product: Product]; history: [product: Product]; retry: []; reset: [] }>();
const checkedIds = defineModel<string[]>('checkedIds', { required: true });
const { t } = useI18n();

const knownCost = (product: Product) => product.stockUnitCost > 0;
const stocks = computed(() => new Map(props.products.map((product) => [product.id, variantStock(product, props.stockVariants)])));
const stockOf = (product: Product) => present(stocks.value.get(product.id));
const stockDetail = (product: Product) => stockOf(product).entries.map((item) => t('products.list.stockDetail', { variant: item.variant ?? t('products.list.stock'), count: item.onHand })).join(', ');

const sellingPriceHeader = computed(() => mainChannelOf(props.channels)?.name ?? t('products.list.sellingPrice'));
const salesYear = computed(() => props.products[0]?.salesYear ?? Number(localDay().slice(0, 4)));

const columns = computed(() => ({
    category: (product: Product) => `${product.categoryName} ${product.displayName}`,
    name: (product: Product) => product.displayName,
    collection: (product: Product) => product.collectionName ?? '',
    stock: (product: Product) => stockOf(product).onHand,
    stockUnitCost: (product: Product) => product.stockUnitCost,
    sellingPrice: (product: Product) => product.sellingPrice,
    sales: (product: Product) => product.sales,
}));

const { sorted, sortBy, ariaSort } = useSort(toRef(props, 'products'), columns, 'category', 'ascending');

const actionsOf = (product: Product) => [
    { label: t('products.list.menu.restock'), icon: PackagePlus, run: () => emit('restock', product) },
    { label: t(product.variants.length ? 'products.list.menu.moveVariant' : 'products.list.menu.makeVariant'), icon: FolderInput, run: () => emit('move', product) },
    { label: t('products.list.menu.edit'), icon: Pencil, run: () => emit('edit', product) },
    ...(product.archivedItself ? [{ label: t('products.list.menu.restore'), icon: ArchiveRestore, run: () => emit('restore', product) }] : []),
    ...(!product.archivedItself && !product.archived ? [{ label: t('products.list.menu.archive'), icon: Archive, run: () => emit('archive', product) }] : []),
    {
        label: t('products.list.menu.remove'),
        title: t('products.list.remove', { name: product.displayName }),
        message: t('products.list.removeMessage'),
        confirmLabel: t('products.list.removeConfirm'),
        icon: Trash2,
        destructive: true,
        run: () => emit('remove', product),
    },
];

const checkedSet = computed(() => new Set(checkedIds.value));

const { noteShift, setChecked } = useCheckedRange(checkedIds, () => sorted.value.map((product) => product.id));
</script>

<template>
    <EmptyState v-if="products.length === 0 && !error">
        <template v-if="filtered">
            {{ t('products.list.noMatch') }}
            <BaseButton variant="ghost" @click="emit('reset')">{{ t('ui.filter.reset') }}</BaseButton>
        </template>
        <template v-else>{{ t('products.list.empty') }}</template>
    </EmptyState>
    <DataTable remember-page v-else :items="sorted" :error="error" class="product-list" @retry="emit('retry')">
        <template #head>
            <tr>
                <th class="product-list__check">
                    <BaseCheckbox :model-value="allSelected" :aria-label="t('products.list.selectAll')" @update:model-value="emit('toggle-all')" />
                </th>
                <SortableHeader :sort="ariaSort('name')" @sort="sortBy('name')">{{ t('products.list.name') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('category')" @sort="sortBy('category')">{{ t('products.list.category') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('collection')" @sort="sortBy('collection')">{{ t('products.list.collection') }}</SortableHeader>
                <th>{{ t('products.list.variants') }}</th>
                <SortableHeader :sort="ariaSort('stock')" numeric @sort="sortBy('stock')">{{ t('products.list.stock') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('stockUnitCost')" numeric @sort="sortBy('stockUnitCost')">{{ t('products.list.cost') }}</SortableHeader>
                <SortableHeader v-if="priced" :sort="ariaSort('sellingPrice')" numeric @sort="sortBy('sellingPrice')">{{ sellingPriceHeader }}</SortableHeader>
                <SortableHeader v-if="priced" :sort="ariaSort('sales')" numeric @sort="sortBy('sales')">{{ t('products.list.sales', { year: salesYear }) }}</SortableHeader>
                <th class="data-table__cell--actions"><VisuallyHidden>{{ t('products.list.actions') }}</VisuallyHidden></th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr
                v-for="product in rows"
                :key="product.id"
                :class="['product-list__row', { 'product-list__row--selected': product.id === selectedId }]"
            >
                <td class="product-list__check">
                    <BaseCheckbox
                        :model-value="checkedSet.has(product.id)"
                        :aria-label="t('products.list.select', { name: product.displayName })"
                        @pointerdown="noteShift"
                        @keydown="noteShift"
                        @update:model-value="setChecked(product.id, $event)"
                    />
                </td>
                <td class="product-list__name data-table__cell--truncate">
                    <a class="data-table__name" :href="`/products/${product.id}`" :title="product.displayName">{{ product.displayName }}</a>
                    <span class="data-table__code">{{ product.reference }}</span>
                </td>
                <td class="data-table__cell--truncate product-list__category-cell" :title="product.categoryName">
                    <span class="product-list__category">
                        <CategoryMark :color="categoryColors.get(product.categoryName)" />
                        <span class="product-list__category-name">{{ product.categoryName }}</span>
                        <StatusBadge v-if="product.archived && !product.archivedItself" :icon="Archive">{{ t('products.list.categoryArchived') }}</StatusBadge>
                    </span>
                </td>
                <td :title="product.collectionName ?? undefined"><span class="product-list__collection">{{ product.collectionName }}</span></td>
                <td class="data-table__cell--truncate product-list__variants" :title="product.variants.join(', ')">
                    {{ product.variants.join(', ') }}
                </td>
                <td class="data-table__cell--number product-list__stock" :title="product.variants.length ? stockDetail(product) : undefined">
                    <StockBadge :units="stockOf(product).onHand" :low="stockOf(product).low" :negative="stockOf(product).negative" class="product-list__flag" />
                    <button type="button" class="product-list__on-hand" :aria-label="t('products.list.stockHistory', { name: product.displayName, count: stockOf(product).onHand })" @click="emit('history', product)">{{ stockOf(product).onHand }}</button>
                </td>
                <td class="data-table__cell--number"><MoneyAmount v-if="knownCost(product)" :cents="product.stockUnitCost" /></td>
                <td v-if="priced" class="data-table__cell--number">
                    <template v-if="severalPrices(product)">{{ t('products.list.from', { price: formatCents(product.sellingPrice) }) }}</template>
                    <MoneyAmount v-else :cents="product.sellingPrice" />
                </td>
                <td v-if="priced" class="data-table__cell--number"><MoneyAmount v-if="product.sales" :cents="product.sales" /></td>
                <td class="data-table__cell--actions"><RowActions :name="product.displayName" :items="actionsOf(product)" /></td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.product-list__row { transition: background var(--transition); }
.product-list__row--selected { background: var(--color-accent-soft); }
.product-list__check { width: 2.5rem; }
.product-list__row :deep(.data-table__cell--actions) { position: sticky; right: 0; background: var(--color-surface); }
.product-list__row:hover :deep(.data-table__cell--actions) { background: var(--color-hover); }
.product-list__row--selected :deep(.data-table__cell--actions) { background: var(--color-accent-soft); }
.product-list__name { --column-max: 10rem; min-width: 8rem; }
.product-list__variants { --column-max: 4.5rem; }
.product-list.data-table :deep(th),
.product-list.data-table :deep(td) { padding-inline: var(--space-2); }
.product-list.data-table :deep(:is(th, td):first-child) { padding-inline-start: var(--space-4); }
.product-list.data-table :deep(:is(th, td):last-child) { padding-inline-end: var(--space-4); }
.product-list__category-cell { --column-max: 6rem; }
.product-list__category { display: flex; align-items: center; gap: var(--space-2); }
.product-list__category-name { overflow: hidden; text-overflow: ellipsis; }
.product-list__collection { display: block; width: max-content; max-width: 7.5rem; font-size: var(--font-size-sm); line-height: 1.3; overflow-wrap: anywhere; }
.product-list__stock { white-space: nowrap; }
.product-list__on-hand {
    padding: 0;
    border: none;
    border-bottom: 0.0625rem dotted var(--color-border-strong);
    background: none;
    color: inherit;
    font: inherit;
    font-variant-numeric: tabular-nums;
    cursor: pointer;
    transition: border-color var(--transition);
}
.product-list__on-hand:hover { border-bottom-color: var(--color-ink); }
.product-list__flag { margin-right: var(--space-1); }

@media (max-width: 87.5rem) {
    .product-list :deep(.data-table__scroll) { margin-inline: calc(-1 * var(--space-5)); }
    .product-list.data-table :deep(th),
    .product-list.data-table :deep(td) { padding-inline: var(--space-1); }
}
</style>
