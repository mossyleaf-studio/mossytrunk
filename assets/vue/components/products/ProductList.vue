<script setup>
import { computed, toRef } from 'vue';
import { VisuallyHidden } from 'reka-ui';
import { Archive, ArchiveRestore, FolderInput, PackagePlus, Pencil, Trash2 } from '@lucide/vue';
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
import TypeMark from '../ui/TypeMark.vue';
import { localDay } from '../../composables/useDate.js';
import { useCheckedRange } from '../../composables/useCheckedRange.js';
import { useSort } from '../../composables/useSort.js';
import { variantStock } from '../../composables/useVariantStock.js';
import { mainChannelOf, otherChannelsOf, ownPriceOn, priceOn } from '../../composables/useChannelPrices.js';

const props = defineProps({
    products: { type: Array, required: true },
    selectedId: { type: String, default: null },
    allSelected: { type: Boolean, default: false },
    typeColors: { type: Map, required: true },
    stockVariants: { type: Array, default: () => [] },
    channels: { type: Array, default: () => [] },
    priced: { type: Boolean, default: true },
    filtered: { type: Boolean, default: false },
    error: { type: Error, default: null },
});
const emit = defineEmits(['edit', 'move', 'remove', 'archive', 'restore', 'toggle-all', 'restock', 'history', 'retry', 'reset']);
const checkedIds = defineModel('checkedIds', { type: Array, required: true });
const { t } = useI18n();

const knownCost = (product) => product.stockUnitCost > 0;
const margin = (product) => (knownCost(product) ? product.sellingPrice - product.stockUnitCost : null);
const stocks = computed(() => new Map(props.products.map((product) => [product.id, variantStock(product, props.stockVariants)])));
const stockOf = (product) => stocks.value.get(product.id);
const stockDetail = (product) => stockOf(product).entries.map((item) => t('products.list.stockDetail', { variant: item.variant ?? t('products.list.stock'), count: item.onHand })).join(', ');

const channelColumn = (channel) => `channel:${channel.id}`;
const otherChannels = computed(() => (props.priced ? otherChannelsOf(props.channels) : []));
const mainChannel = computed(() => mainChannelOf(props.channels));
const sellingPriceHeader = computed(() => mainChannel.value?.name ?? t('products.list.sellingPrice'));

const columns = computed(() => ({
    type: (product) => `${product.typeName} ${product.displayName}`,
    name: (product) => product.displayName,
    collection: (product) => product.collectionName ?? '',
    stock: (product) => stockOf(product).onHand,
    stockUnitCost: (product) => product.stockUnitCost,
    sellingPrice: (product) => product.sellingPrice,
    margin,
    sales: (product) => product.sales,
    ...Object.fromEntries(otherChannels.value.map((channel) => [channelColumn(channel), (product) => priceOn(product, channel)])),
}));

const { sorted, sortBy, ariaSort } = useSort(toRef(props, 'products'), columns, 'type', 'ascending');
const salesYear = computed(() => props.products[0]?.salesYear ?? Number(localDay().slice(0, 4)));

const actionsOf = (product) => [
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
    <DataTable remember-page v-else :items="sorted" :error="error" @retry="emit('retry')">
        <template #head>
            <tr>
                <th class="product-list__check">
                    <BaseCheckbox :model-value="allSelected" :aria-label="t('products.list.selectAll')" @update:model-value="emit('toggle-all')" />
                </th>
                <SortableHeader :sort="ariaSort('name')" @sort="sortBy('name')">{{ t('products.list.name') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('type')" @sort="sortBy('type')">{{ t('products.list.type') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('collection')" @sort="sortBy('collection')">{{ t('products.list.collection') }}</SortableHeader>
                <th>{{ t('products.list.variants') }}</th>
                <SortableHeader :sort="ariaSort('stock')" numeric @sort="sortBy('stock')">{{ t('products.list.stock') }}</SortableHeader>
                <SortableHeader :sort="ariaSort('stockUnitCost')" numeric @sort="sortBy('stockUnitCost')">{{ t('products.list.cost') }}</SortableHeader>
                <SortableHeader v-if="priced" :sort="ariaSort('sellingPrice')" numeric @sort="sortBy('sellingPrice')">{{ sellingPriceHeader }}</SortableHeader>
                <SortableHeader v-for="channel in otherChannels" :key="channel.id" :sort="ariaSort(channelColumn(channel))" numeric @sort="sortBy(channelColumn(channel))">{{ channel.name }}</SortableHeader>
                <SortableHeader v-if="priced" :sort="ariaSort('margin')" numeric @sort="sortBy('margin')">{{ t('products.list.margin') }}</SortableHeader>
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
                <td>
                    <span class="product-list__type"><TypeMark :color="typeColors.get(product.typeName)" />{{ product.typeName }}</span>
                    <StatusBadge v-if="product.archived && !product.archivedItself" :icon="Archive">{{ t('products.list.typeArchived') }}</StatusBadge>
                </td>
                <td class="product-list__collection">{{ product.collectionName }}</td>
                <td class="data-table__cell--truncate product-list__variants" :title="product.variants.join(', ')">
                    <template v-if="product.variants.length === 0"><span class="product-list__muted">{{ t('products.single') }}</span></template>
                    <template v-else>{{ product.variants.join(', ') }}</template>
                </td>
                <td class="data-table__cell--number product-list__stock" :title="product.variants.length ? stockDetail(product) : null">
                    <StockBadge :units="stockOf(product).onHand" :low="stockOf(product).low" :negative="stockOf(product).negative" class="product-list__flag" />
                    <button type="button" class="product-list__on-hand" :aria-label="t('products.list.stockHistory', { name: product.displayName })" @click="emit('history', product)">{{ stockOf(product).onHand }}</button>
                </td>
                <td class="data-table__cell--number"><MoneyAmount v-if="knownCost(product)" :cents="product.stockUnitCost" /></td>
                <td v-if="priced" class="data-table__cell--number"><MoneyAmount :cents="product.sellingPrice" /></td>
                <td
                    v-for="channel in otherChannels"
                    :key="channel.id"
                    :class="['data-table__cell--number', { 'product-list__follows': ownPriceOn(product, channel) === null }]"
                    :title="ownPriceOn(product, channel) === null ? t('products.list.followsSellingPrice', { channel: mainChannel?.name ?? '' }) : null"
                >
                    <MoneyAmount :cents="priceOn(product, channel)" />
                </td>
                <td v-if="priced" class="data-table__cell--number"><MoneyAmount v-if="knownCost(product)" :cents="margin(product)" /></td>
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
.product-list__name { --column-max: 14rem; min-width: 11rem; }
.product-list__variants { --column-max: 7rem; }
.product-list__type { display: inline-flex; align-items: center; gap: var(--space-2); margin-right: var(--space-2); white-space: nowrap; }
.product-list__collection { white-space: nowrap; }
.product-list__follows { color: var(--color-subtle); }
.product-list__muted { color: var(--color-subtle); }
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
</style>
