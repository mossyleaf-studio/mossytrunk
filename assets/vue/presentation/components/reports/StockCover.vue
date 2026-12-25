<script setup lang="ts">
import { present } from '../../../domain/present.ts';
import { computed } from 'vue';
import { ToggleGroupItem, VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import Notice from '../ui/Notice.vue';
import StockStateBadge from './StockStateBadge.vue';
import type { AnalysisProduct, ProductsAnalysis } from '../../../domain/productReport.ts';
import type { StockLevel } from '../../../domain/productReport.ts';

const props = withDefaults(defineProps<{
    analysis: ProductsAnalysis;
    selectedId?: string | undefined;
}>(), { selectedId: '' });
const emit = defineEmits<{ select: [product: AnalysisProduct] }>();
const { t, n } = useI18n();

const SHORTEST = 'shortest';
const compare = (a: number, b: number) => (a === b ? 0 : a < b ? -1 : 1);
const coverOf = (product: AnalysisProduct) => product.coverOrders ?? Infinity;
const ORDERS: Record<string, (a: AnalysisProduct, b: AnalysisProduct) => number> = {
    shortest: (a, b) => compare(coverOf(a), coverOf(b)),
    longest: (a, b) => compare(coverOf(b), coverOf(a)),
    onHand: (a, b) => b.onHand - a.onHand,
};

const chosenSort = defineModel<string>({ default: SHORTEST });
const sort = computed({
    get: () => (Object.hasOwn(ORDERS, chosenSort.value) ? chosenSort.value : SHORTEST),
    set: (value: string) => { chosenSort.value = value; },
});

const current = computed(() => props.analysis.period.current);
const ordered = computed(() => [...props.analysis.products].sort((a, b) => present(ORDERS[sort.value])(a, b) || b.units - a.units || a.name.localeCompare(b.name)));
const example = computed(() => props.analysis.products.find((product): product is AnalysisProduct & { coverOrders: number } => product.coverOrders !== null && product.per100Orders !== null && product.onHand > 0));
const countWhere = (state: StockLevel) => props.analysis.products.filter((product) => product.stock === state).length;
const widest = computed(() => Math.max(1, ...props.analysis.products.map((product) => product.units + product.onHand)));
const share = (units: number) => `${(units / widest.value) * 100}%`;
</script>

<template>
    <BaseCard :title="t('reports-stock.title')" class="stock-cover">
        <EmptyState v-if="analysis.orders === 0">{{ t('reports-stock.empty') }}</EmptyState>
        <Notice v-else-if="!current" tone="success">{{ t('reports-stock.past') }}</Notice>
        <div v-else class="stock-cover__body">
            <div class="stock-cover__summary">
                <p class="stock-cover__headline">
                    {{ t('reports-stock.headline', { stock: t('reports-stock.units', { count: n(analysis.totals.onHand) }, analysis.totals.onHand), out: t('reports-stock.out', { count: countWhere('out') }, countWhere('out')), low: t('reports-stock.low', { count: countWhere('low') }, countWhere('low')) }) }}
                </p>
                <p v-if="analysis.busiestEvent" class="stock-cover__hint">
                    {{ t('reports-stock.busiest', { event: analysis.busiestEvent.name, orders: t('reports-stock.orders', { count: analysis.busiestEvent.orders }, analysis.busiestEvent.orders) }) }}
                </p>
            </div>

            <FormDisclosure :title="t('reports.analysis.how.title')">
                <p class="stock-cover__how">{{ t('reports-stock.howCover') }}</p>
                <p v-if="example" class="stock-cover__how">
                    {{ t('reports-stock.howExample', { name: example.name, onHand: n(example.onHand), exposure: n(example.exposure), units: n(example.units), cover: t('reports-stock.orders', { count: n(example.coverOrders) }, example.coverOrders) }) }}
                </p>
                <p v-if="analysis.busiestEvent" class="stock-cover__how">
                    {{ t('reports-stock.howLow', { event: analysis.busiestEvent.name, orders: t('reports-stock.orders', { count: analysis.busiestEvent.orders }, analysis.busiestEvent.orders) }) }}
                </p>
                <p class="stock-cover__how">{{ t('reports-stock.howNoSales') }}</p>
            </FormDisclosure>

            <div class="stock-cover__controls">
                <p class="stock-cover__legend">
                    <span class="stock-cover__swatch stock-cover__swatch--sold" aria-hidden="true" />{{ t('reports-stock.legendSold') }}
                    <span class="stock-cover__swatch stock-cover__swatch--stock" aria-hidden="true" />{{ t('reports-stock.legendStock') }}
                </p>
                <ChoiceGroup v-model="sort" class="stock-cover__sorts" :aria-label="t('reports-stock.sortBy')">
                    <ToggleGroupItem v-for="key in Object.keys(ORDERS)" :key="key" :value="key" class="stock-cover__sort">{{ t(`reports-stock.sorts.${key}`) }}</ToggleGroupItem>
                </ChoiceGroup>
            </div>

            <DataTable fit fixed :items="ordered" class="stock-cover__table">
                <template #head>
                    <tr>
                        <th class="stock-cover__col-name">{{ t('reports-stock.columns.product') }}</th>
                        <th class="stock-cover__col-units data-table__cell--number">{{ t('reports-stock.columns.sold') }}</th>
                        <th class="stock-cover__col-units data-table__cell--number">{{ t('reports-stock.columns.stock') }}</th>
                        <th class="stock-cover__col-track"><VisuallyHidden>{{ t('reports-stock.columns.share') }}</VisuallyHidden></th>
                        <th class="stock-cover__col-cover data-table__cell--number">{{ t('reports-stock.columns.cover') }}</th>
                    </tr>
                </template>
                <template #default="{ rows }">
                    <tr v-for="product in rows" :key="product.id" :class="['stock-cover__row', { 'stock-cover__row--selected': product.id === selectedId }]" @click="emit('select', product)">
                        <td>
                            <button type="button" class="stock-cover__name" :aria-pressed="product.id === selectedId" :aria-label="t('reports.palmares.select', { name: product.name })">
                                {{ product.name }}
                            </button>
                        </td>
                        <td class="data-table__cell--number">{{ n(product.units) }}</td>
                        <td class="data-table__cell--number">{{ n(product.onHand) }}</td>
                        <td class="stock-cover__col-track">
                            <span class="stock-cover__track" aria-hidden="true">
                                <span v-if="product.units > 0" class="stock-cover__sold" :style="{ width: share(product.units) }" />
                                <span v-if="product.onHand > 0" class="stock-cover__stock" :style="{ width: share(product.onHand) }" />
                            </span>
                        </td>
                        <td>
                            <span class="stock-cover__cover">
                                <StockStateBadge :state="product.stock" />
                                <span v-if="product.stock !== 'out'" class="stock-cover__lasts">{{ product.coverOrders === null ? t('reports-stock.noSales') : t('reports-stock.lasts', { count: n(product.coverOrders) }, product.coverOrders) }}</span>
                            </span>
                        </td>
                    </tr>
                </template>
            </DataTable>
        </div>
    </BaseCard>
</template>

<style scoped>
.stock-cover__body { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.stock-cover__summary { display: flex; flex-direction: column; gap: var(--space-1); }
.stock-cover__headline { margin: 0; font-size: var(--font-size-lg); font-weight: 600; }
.stock-cover__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.stock-cover__how { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.stock-cover__controls { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-3); }
.stock-cover__sorts { display: flex; flex-wrap: wrap; gap: var(--space-3); }

.stock-cover__sort {
    padding: var(--space-1) 0;
    border: none;
    border-bottom: 0.125rem solid transparent;
    background: none;
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-sm);
    cursor: pointer;
    transition: color var(--transition), border-color var(--transition);
}

.stock-cover__sort:hover { color: var(--color-ink); }
.stock-cover__sort[data-state='on'] { border-bottom-color: var(--color-ink); color: var(--color-ink); font-weight: 600; }

.stock-cover__legend { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.stock-cover__swatch { display: inline-block; width: 0.75rem; height: 0.75rem; border-radius: 0.125rem; }
.stock-cover__swatch + .stock-cover__swatch,
.stock-cover__swatch--stock { margin-left: var(--space-2); }
.stock-cover__swatch--sold,
.stock-cover__sold { background: var(--color-accent); }
.stock-cover__swatch--stock,
.stock-cover__stock { background: var(--color-border-strong); }

.stock-cover__col-units { width: 6rem; }
.stock-cover__col-cover { width: 16rem; }
.stock-cover__row { cursor: pointer; }
.stock-cover .stock-cover__row td:first-child { border-left: 0.125rem solid transparent; }
.stock-cover .stock-cover__row--selected td { background: var(--color-bg); }
.stock-cover .stock-cover__row--selected td:first-child { border-left-color: var(--color-accent); }
.stock-cover__name { width: 100%; padding: var(--space-1) 0; border: none; background: none; color: inherit; font: inherit; text-align: left; overflow-wrap: anywhere; cursor: pointer; }
.stock-cover__track { display: flex; gap: 0.125rem; height: 0.875rem; }
.stock-cover__sold,
.stock-cover__stock { flex: none; height: 100%; min-width: 0.125rem; }
.stock-cover__sold { border-radius: 0.125rem 0 0 0.125rem; }
.stock-cover__stock { border-radius: 0 0.125rem 0.125rem 0; }
.stock-cover__sold:only-child { border-radius: 0.125rem; }
.stock-cover__stock:only-child { border-radius: 0.125rem; }
.stock-cover__cover { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-1) var(--space-2); }
.stock-cover__lasts { font-variant-numeric: tabular-nums; font-weight: 600; text-align: right; }

@media (max-width: 64rem) {
    .stock-cover__col-track { display: none; }
    .stock-cover__col-units { width: 4.5rem; }
    .stock-cover__col-cover { width: 7.5rem; }
    .stock-cover .stock-cover__table :is(th, td) { padding-inline: var(--space-2); }
}

@media (max-width: 40rem) {
    .stock-cover__col-units { width: 3.25rem; }
    .stock-cover__col-cover { width: 6.5rem; }
    .stock-cover .stock-cover__table :is(th, td) { padding-inline: var(--space-1); }
    .stock-cover .stock-cover__table th { white-space: normal; }
}
</style>
